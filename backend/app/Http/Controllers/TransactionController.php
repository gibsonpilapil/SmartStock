<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Exports\TransactionsExport;
use Maatwebsite\Excel\Facades\Excel;
use Inertia\Inertia;

class TransactionController extends Controller
{
    /**
     * Display transaction list.
     */
    public function index()
    {
        $query = Transaction::with(['product', 'user'])
            ->orderBy('created_at', 'desc');

        if (session('user_role') === 'Manager') {
            $query->whereHas('product', function ($pq) {
                $pq->where('user_id', session('user_id'));
            });
        }

        $transactions = $query->paginate(20);

        return Inertia::render('Transactions/Index', [
            'transactions' => $transactions->items(),
            'links' => $transactions->linkCollection()->toArray(),
        ]);
    }

    /**
     * Show transaction creation form.
     */
    public function create()
    {
        if (session('user_role') !== 'Manager') {
            return redirect()->route('transactions.index')->withErrors(['error' => 'Access denied. Admins have view-only access. Only Managers can record stock movements.']);
        }

        $products = Product::where('user_id', session('user_id'))->with('category')->get();
        return Inertia::render('Transactions/Create', [
            'products' => $products
        ]);
    }

    /**
     * Store new transaction(s) / Restock session.
     */
    public function store(Request $request)
    {
        // Only Manager may create manual stock transactions via the web portal.
        if (session('user_role') !== 'Manager') {
            return redirect()->route('transactions.index')->withErrors(['error' => 'Access denied. Admins have view-only access. Only Managers can record stock transactions.']);
        }

        // Support bulk restock/purchase intake
        if ($request->has('items') && is_array($request->items)) {
            $validated = $request->validate([
                'supplier' => 'nullable|string|max:255',
                'purchase_date' => 'required|date',
                'other_costs' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string|max:1000',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.cost_per_unit' => 'required|numeric|min:0',
            ]);

            // Tenant scoping: every intake product must belong to this
            // Manager's store. Checked BEFORE the transaction opens so a
            // violation cannot half-commit a purchase.
            foreach ($validated['items'] as $item) {
                $p = Product::find($item['product_id']);
                if (!$p || (int) $p->user_id !== (int) session('user_id')) {
                    return back()->withErrors(['items' => "Access denied. Product '" . ($p->name ?? "#{$item['product_id']}") . "' does not belong to your store."]);
                }
            }

            return DB::transaction(function () use ($validated, $request) {
                $otherCosts = floatval($validated['other_costs'] ?? 0);
                $itemsTotal = 0;

                foreach ($validated['items'] as $item) {
                    $itemsTotal += floatval($item['quantity']) * floatval($item['cost_per_unit']);
                }

                $totalCost = $itemsTotal + $otherCosts;
                $userId = \App\Helpers\ActivityLogger::currentUserId($request);

                $purchase = \App\Models\Purchase::create([
                    'user_id' => $userId,
                    'supplier' => $validated['supplier'] ?? null,
                    'purchase_date' => $validated['purchase_date'],
                    'other_costs' => $otherCosts,
                    'total_cost' => $totalCost,
                    'notes' => $validated['notes'] ?? null,
                ]);

                foreach ($validated['items'] as $item) {
                    $qty = intval($item['quantity']);
                    $costPerUnit = floatval($item['cost_per_unit']);
                    $subtotal = $qty * $costPerUnit;

                    \App\Models\PurchaseItem::create([
                        'purchase_id' => $purchase->id,
                        'product_id' => $item['product_id'],
                        'quantity' => $qty,
                        'cost_per_unit' => $costPerUnit,
                        'subtotal' => $subtotal,
                    ]);

                    $product = Product::lockForUpdate()->findOrFail($item['product_id']);
                    $oldQuantity = $product->quantity;
                    $product->quantity += $qty;
                    $product->updateStatus();
                    $product->save();

                    $supplierInfo = !empty($validated['supplier']) ? " from {$validated['supplier']}" : "";
                    $transaction = Transaction::create([
                        'product_id' => $product->id,
                        'user_id' => $userId,
                        'type' => 'stock_in',
                        'quantity' => $qty,
                        'notes' => "Purchase #{$purchase->id}{$supplierInfo}" . (!empty($validated['notes']) ? " - {$validated['notes']}" : ""),
                    ]);

                    \App\Helpers\ActivityLogger::log(
                        'stock_in',
                        'Transaction',
                        $transaction->id,
                        "Stock In (+{$qty} {$product->unit}) for '{$product->name}' via Purchase #{$purchase->id}"
                    );

                    \App\Services\PushNotificationService::checkAndNotifyStockTransition($product, $oldQuantity);
                }

                \App\Helpers\ActivityLogger::log(
                    'create',
                    'Purchase',
                    $purchase->id,
                    "Recorded restock purchase #{$purchase->id} with " . count($validated['items']) . " item(s) (Total: ₱" . number_format($purchase->total_cost, 2) . ")"
                );

                return redirect()->route('transactions.index')
                    ->with('success', "Restock intake recorded successfully! (" . count($validated['items']) . " items added to inventory)");
            });
        }

        // Single stock movement fallback
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'type'       => 'required|in:stock_in,stock_out',
            'quantity'   => 'required|integer|min:1',
            'notes'      => 'nullable|string',
        ]);

        return DB::transaction(function () use ($validated, $request) {
            $product = Product::lockForUpdate()->findOrFail($validated['product_id']);

            // Tenant scoping: the product must belong to this Manager's store.
            if ((int) $product->user_id !== (int) session('user_id')) {
                return back()->withErrors(['product_id' => "Access denied. Product '{$product->name}' does not belong to your store."]);
            }

            if ($validated['type'] === 'stock_out' && $product->quantity < $validated['quantity']) {
                return back()->withErrors(['quantity' => 'Insufficient stock available']);
            }

            // Create transaction
            $transaction = Transaction::create([
                'product_id' => $validated['product_id'],
                'user_id'    => \App\Helpers\ActivityLogger::currentUserId($request),
                'type'       => $validated['type'],
                'quantity'   => $validated['quantity'],
                'notes'      => $validated['notes'],
            ]);

            $oldQuantity = $product->quantity;

            // Update product quantity
            if ($validated['type'] === 'stock_in') {
                $product->quantity += $validated['quantity'];
            } else {
                $product->quantity -= $validated['quantity'];
            }

            $product->updateStatus();
            $product->save();

            \App\Helpers\ActivityLogger::log(
                $validated['type'],
                'Transaction',
                $transaction->id,
                ($validated['type'] === 'stock_in' ? 'Stock In (+' : 'Stock Out (-') . "{$validated['quantity']} {$product->unit}) for '{$product->name}'" . ($validated['notes'] ? " [Notes: {$validated['notes']}]" : "")
            );

            // Fire push notification IF stock status transitioned into low/out
            \App\Services\PushNotificationService::checkAndNotifyStockTransition(
                $product,
                $oldQuantity
            );

            return redirect()->route('transactions.index')
                ->with('success', 'Transaction completed successfully');
        });
    }

    /**
     * Show a single transaction.
     */
    public function show(Transaction $transaction)
    {
        // Tenant scoping: a Manager only sees their own store's transactions.
        if (session('user_role') === 'Manager'
            && (int) ($transaction->product?->user_id ?? 0) !== (int) session('user_id')) {
            return redirect()->route('transactions.index')
                ->withErrors(['error' => 'Access denied. This transaction belongs to another store.']);
        }

        $transaction->load(['product', 'user']);
        return inertia('Transactions/Show', compact('transaction'));
    }

    /**
     * Delete a transaction.
     */
    public function destroy(Transaction $transaction)
    {
        // Deleting financial/audit records in web is Manager only (Admins have view-only access).
        if (session('user_role') !== 'Manager') {
            return redirect()->route('transactions.index')->withErrors(['error' => 'Access denied. Admins have view-only access. Only Managers can delete transactions.']);
        }

        // Tenant scoping: a Manager only deletes their own store's transactions.
        if ((int) ($transaction->product?->user_id ?? 0) !== (int) session('user_id')) {
            return redirect()->route('transactions.index')->withErrors(['error' => 'Access denied. This transaction belongs to another store.']);
        }

        // System-generated entries are not deletable here: a POS sale's
        // stock_out, a void's reversal stock_in, and a purchase's
        // stock_in are the ledger half of a Sale/Void/Purchase record.
        // Reversing one from this screen would move stock while the
        // parent record stays untouched (the sale remains 'completed',
        // its points/credit unreversed). The ledger has no
        // sale_id/purchase_id columns, so these entries are identified
        // by the note prefixes written when they were created.
        $notes = (string) ($transaction->notes ?? '');
        if (str_starts_with($notes, '[POS Sale Invoice #')
            || str_starts_with($notes, '[VOID / Reversal of POS Sale #')
            || preg_match('/^Purchase #\d+/', $notes)) {
            return redirect()->route('transactions.index')->withErrors(['error' => 'This entry was generated by a POS sale, void, or purchase and cannot be deleted here. Void the sale or delete the purchase instead.']);
        }

        return DB::transaction(function () use ($transaction) {
            // Reverse the stock effect before deleting the record —
            // previously the ledger entry vanished while the quantity
            // change stayed, so stock and Stock Logs diverged silently.
            $product = $transaction->product_id
                ? Product::lockForUpdate()->find($transaction->product_id)
                : null;

            if ($product) {
                if ($transaction->type === 'stock_in') {
                    $product->quantity = max(0, $product->quantity - $transaction->quantity);
                } elseif ($transaction->type === 'stock_out') {
                    $product->quantity += $transaction->quantity;
                }
                $product->updateStatus();
                $product->save();
            }

            \App\Helpers\ActivityLogger::log(
                'delete',
                'Transaction',
                $transaction->id,
                "Deleted transaction record #{$transaction->id} ({$transaction->type} {$transaction->quantity}) and reversed its stock effect"
            );

            $transaction->delete();

            return redirect()->route('transactions.index')
                ->with('success', 'Transaction deleted and its stock effect reversed');
        });
    }

    /**
     * Export transactions to CSV (simple version).
     */
    public function exportCsv()
    {
        $transactions = Transaction::with(['product', 'user'])->get();

        $filename = 'transactions_' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function () use ($transactions) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Date', 'Product', 'Type', 'Quantity', 'User', 'Notes']);

            foreach ($transactions as $t) {
                fputcsv($file, [
                    $t->created_at->format('Y-m-d H:i:s'),
                    $t->product->name ?? 'N/A',
                    ucfirst(str_replace('_', ' ', $t->type)),
                    $t->quantity,
                    $t->user->name ?? 'N/A',
                    $t->notes,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export transactions to Excel.
     */
    public function exportExcel()
    {
        return Excel::download(
            new TransactionsExport,
            'transactions_' . date('Y-m-d') . '.xlsx'
        );
    }

    /**
     * Export CSV (detailed version with BOM).
     */
    public function export()
    {
        $query = Transaction::with(['product', 'user'])
            ->orderBy('created_at', 'desc');

        if (session('user_role') === 'Manager') {
            $query->whereHas('product', function ($pq) {
                $pq->where('user_id', session('user_id'));
            });
        }

        $transactions = $query->get();

        $filename = 'transactions_' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function() use ($transactions) {
            $file = fopen('php://output', 'w');

            // UTF-8 BOM
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, ['ID', 'Date & Time', 'Product', 'Type', 'Quantity', 'User', 'Notes']);

            foreach ($transactions as $t) {
                fputcsv($file, [
                    $t->id,
                    $t->created_at->format('Y-m-d H:i:s'),
                    $t->product->name ?? 'N/A',
                    ucfirst(str_replace('_', ' ', $t->type)),
                    $t->quantity . ' ' . ($t->product->unit ?? 'pcs'),
                    $t->user->name ?? 'N/A',
                    $t->notes ?? '-',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}