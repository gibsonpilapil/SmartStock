<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Transaction;
use App\Helpers\ActivityLogger;
use App\Services\ValidationService;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Illuminate\Support\Facades\Log;

class ProductController extends Controller
{
    /**
     * Gate: Manager can only view and manage products they created.
     */
    private function ensureOwnership(Product $product): ?\Illuminate\Http\RedirectResponse
    {
        if (session('user_role') === 'Manager' && (!$product->user_id || $product->user_id != session('user_id'))) {
            return redirect()->route('products.index')->withErrors(['error' => 'Access denied. You can only manage your own store\'s products.']);
        }
        return null;
    }

    /**
     * Find a product already in the given store (products.user_id) with the
     * same barcode or the same name. Barcode wins when both would match
     * different products. Returns null when there is no duplicate.
     */
    private function findExistingStoreProduct($storeOwnerId, ?string $barcode, string $name): ?Product
    {
        // withTrashed: a soft-deleted product still reserves its barcode in
        // the (user_id, barcode) unique index. If this lookup could not see
        // trashed rows, re-adding a deleted product would fall through to a
        // fresh insert and crash on that index (HTTP 500). Matching the
        // trashed row lets the merge path restore it instead.
        $query = Product::withTrashed()->where('user_id', $storeOwnerId);

        $barcode = is_string($barcode) ? trim($barcode) : null;
        if ($barcode !== null && $barcode !== '') {
            $byBarcode = (clone $query)->where('barcode', $barcode)->first();
            if ($byBarcode) {
                return $byBarcode;
            }
        }

        return (clone $query)
            ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($name))])
            ->first();
    }

    public function index()
    {
        $query = Product::with('category');
        if (session('user_role') === 'Manager') {
            $query->where('user_id', session('user_id'));
        }
        $products = $query->get();
        return Inertia::render('Products/Index', ['products' => $products]);
    }

    public function create()
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('products.index')->with('error', 'Access denied. Only Administrators and Managers can add products.');
        }

        $categories = Category::select('id', 'name')->orderBy('name')->get()->unique('name')->values();
        return Inertia::render('Products/Create', ['categories' => $categories]);
    }

    public function store(Request $request)
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('products.index')->with('error', 'Access denied. Only Administrators and Managers can add products.');
        }

        try {
            $validated = ValidationService::validateProduct($request->all());
            $validated['user_id'] = session('user_id');

            // Duplicate merge: if this store already has a product with the
            // same barcode (checked first, it is the stronger identifier) or
            // the same name (case-insensitive), add the incoming quantity to
            // that product instead of creating a separate duplicate product.
            $existing = $this->findExistingStoreProduct(
                $validated['user_id'],
                $validated['barcode'] ?? null,
                $validated['name']
            );

            if ($existing) {
                $addedQuantity = (int) $validated['quantity'];
                $matchedBy = !empty($validated['barcode']) && $existing->barcode === trim($validated['barcode'])
                    ? 'barcode'
                    : 'name';

                $wasTrashed = $existing->trashed();

                $product = DB::transaction(function () use ($existing, $validated, $addedQuantity, $matchedBy) {
                    $product = Product::withTrashed()->lockForUpdate()->findOrFail($existing->id);

                    // Revive a soft-deleted match: restoring keeps the same
                    // row (and its barcode reservation) instead of inserting
                    // a colliding one.
                    if ($product->trashed()) {
                        $product->restore();
                    }

                    // Adopt the incoming barcode only when the existing
                    // product has none; its other details are kept as-is.
                    if (empty($product->barcode) && !empty($validated['barcode'])) {
                        $product->barcode = $validated['barcode'];
                    }

                    $product->quantity += $addedQuantity;
                    $product->updateStatus();
                    $product->save();

                    if ($addedQuantity > 0) {
                        Transaction::create([
                            'product_id' => $product->id,
                            'user_id' => session('user_id'),
                            'type' => 'stock_in',
                            'quantity' => $addedQuantity,
                            'notes' => "Restock via duplicate product add (same {$matchedBy})",
                        ]);
                    }

                    return $product;
                });

                ActivityLogger::log('update', 'Product', $product->id, "Added {$addedQuantity} {$product->unit} to existing product '{$product->name}' (duplicate {$matchedBy} on create — merged instead of creating a duplicate)" . ($wasTrashed ? '; restored a previously deleted product' : ''));

                Log::info('Product create merged into existing product', [
                    'product_id' => $product->id,
                    'user_id' => session('user_id'),
                    'product_name' => $product->name,
                    'matched_by' => $matchedBy,
                    'added_quantity' => $addedQuantity,
                ]);

                $successMessage = $wasTrashed
                    ? "Product was previously deleted (same {$matchedBy}) — restored it and added {$addedQuantity} to '{$product->name}' instead of creating a duplicate"
                    : "Product already exists (same {$matchedBy}) — added {$addedQuantity} to '{$product->name}' instead of creating a duplicate";

                return redirect()->route('products.index')
                    ->with('success', $successMessage);
            }

            $product = Product::create($validated);
            $product->updateStatus();
            $product->save();

            // Record the opening stock in the stock movement ledger so a new
            // product's initial quantity appears in Stock Logs.
            if ($product->quantity > 0) {
                Transaction::create([
                    'product_id' => $product->id,
                    'user_id' => session('user_id'),
                    'type' => 'stock_in',
                    'quantity' => $product->quantity,
                    'notes' => 'Initial stock (new product)',
                ]);
            }

            ActivityLogger::log('create', 'Product', $product->id, "Created product '{$product->name}' with {$product->quantity} {$product->unit}");

            Log::info('Product created successfully', [
                'product_id' => $product->id,
                'user_id' => session('user_id'),
                'product_name' => $product->name
            ]);

            return redirect()->route('products.index')
                ->with('success', 'Product added successfully');
        } catch (\Exception $e) {
            Log::error('Failed to create product', [
                'error' => $e->getMessage(),
                'user_id' => session('user_id'),
                'request_data' => $request->all()
            ]);

            return back()->with('error', 'Failed to create product. Please try again.')
                ->withInput();
        }
    }

    public function show(Product $product)
    {
        if ($redirect = $this->ensureOwnership($product)) {
            return $redirect;
        }
        $product->load('category', 'transactions.user');
        return Inertia::render('Products/Show', ['product' => $product]);
    }

    public function edit(Product $product)
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('products.index')->with('error', 'Access denied. Only Administrators and Managers can edit products.');
        }

        if ($redirect = $this->ensureOwnership($product)) {
            return $redirect;
        }

        $categories = Category::select('id', 'name')->orderBy('name')->get()->unique('name')->values();
        return Inertia::render('Products/Edit', ['product' => $product, 'categories' => $categories]);
    }

    public function update(Request $request, Product $product)
    {
        if (!in_array(session('user_role'), ['Admin', 'Manager'])) {
            return redirect()->route('products.index')->with('error', 'Access denied. Only Administrators and Managers can edit products.');
        }

        if ($redirect = $this->ensureOwnership($product)) {
            return $redirect;
        }

        try {
            $data = $request->all();
            $data['id'] = $product->id;
            $validated = ValidationService::validateProduct($data, true, $product->user_id);

            $oldValues = $product->only(['name', 'quantity', 'unit_price', 'min_stock', 'max_stock', 'expiry_date', 'barcode']);
            $product->update($validated);
            $product->updateStatus();
            $product->save(); // persist the recomputed status — updateStatus() only mutates in memory

            // If the edit changed the quantity, record the difference in the
            // stock movement ledger so it appears in Stock Logs.
            $quantityDelta = (int) $product->quantity - (int) ($oldValues['quantity'] ?? $product->quantity);
            if ($quantityDelta !== 0) {
                Transaction::create([
                    'product_id' => $product->id,
                    'user_id' => session('user_id'),
                    'type' => $quantityDelta > 0 ? 'stock_in' : 'stock_out',
                    'quantity' => abs($quantityDelta),
                    'notes' => '[Product Edit] Quantity adjustment: ' . ($quantityDelta > 0 ? "+{$quantityDelta}" : "{$quantityDelta}"),
                ]);
            }

            ActivityLogger::log('update', 'Product', $product->id, "Updated product '{$product->name}'", [
                'old' => $oldValues,
                'new' => $product->only(['name', 'quantity', 'unit_price', 'min_stock', 'max_stock', 'expiry_date', 'barcode'])
            ]);

            Log::info('Product updated successfully', [
                'product_id' => $product->id,
                'user_id' => session('user_id'),
                'product_name' => $product->name
            ]);

            return redirect()->route('products.index')
                ->with('success', 'Product updated successfully');
        } catch (\Exception $e) {
            Log::error('Failed to update product', [
                'error' => $e->getMessage(),
                'user_id' => session('user_id'),
                'product_id' => $product->id,
                'request_data' => $request->all()
            ]);

            return back()->with('error', 'Failed to update product. Please try again.')
                ->withInput();
        }
    }

    public function destroy(Product $product)
    {
        if (session('user_role') !== 'Manager') {
            return redirect()->route('products.index')->with('error', 'Access denied. Admins have view-only access to inventory. Only Managers can delete products.');
        }

        if ($redirect = $this->ensureOwnership($product)) {
            return $redirect;
        }

        try {
            $productName = $product->name;
            $productId = $product->id;
            
            ActivityLogger::log('delete', 'Product', $productId, "Deleted product '{$productName}'");
            $product->delete();

            Log::info('Product deleted successfully', [
                'product_id' => $productId,
                'user_id' => session('user_id'),
                'product_name' => $productName
            ]);

            return redirect()->route('products.index')
                ->with('success', 'Product deleted successfully');
        } catch (\Exception $e) {
            Log::error('Failed to delete product', [
                'error' => $e->getMessage(),
                'user_id' => session('user_id'),
                'product_id' => $product->id
            ]);

            return back()->with('error', 'Failed to delete product. Please try again.');
        }
    }

    public function logWaste(Request $request, Product $product)
    {
        if (session('user_role') !== 'Manager') {
            return back()->with('error', 'Only Managers can record product waste.');
        }

        if ($redirect = $this->ensureOwnership($product)) {
            return $redirect;
        }

        $request->validate([
            'quantity' => 'required|integer|min:1|max:' . max(1, $product->quantity),
            'reason' => 'required|string|max:255',
        ]);

        $qty = $request->quantity;
        $reason = $request->reason;

        DB::transaction(function () use ($product, $qty, $reason, $request) {
            Transaction::create([
                'product_id' => $product->id,
                'user_id' => \App\Helpers\ActivityLogger::currentUserId($request),
                'type' => 'stock_out',
                'quantity' => $qty,
                'notes' => "[Waste / Discard] Reason: {$reason}",
            ]);

            $product->quantity = max(0, $product->quantity - $qty);
            $product->updateStatus();
            $product->save();
        });

        ActivityLogger::log('waste', 'Product', $product->id, "Logged {$qty} {$product->unit} of '{$product->name}' as Waste ({$reason})");

        return back()->with('success', "Logged {$qty} {$product->unit} as waste successfully.");
    }

    public function export()
    {
        $query = Product::with('category')->orderBy('created_at', 'desc');
        if (session('user_role') === 'Manager') {
            $query->where('user_id', session('user_id'));
        }
        $products = $query->get();
        
        $filename = 'products_inventory_' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function() use ($products) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            
            fputcsv($file, [
                'ID', 'Product Name', 'Category', 'Quantity', 'Unit',
                'Unit Price (₱)', 'Total Price (₱)', 'Status', 'Max Stock',
                'Min Stock', 'Expiry Date', 'Barcode', 'Created At'
            ]);
            
            foreach ($products as $product) {
                fputcsv($file, [
                    $product->id,
                    $product->name,
                    $product->category ? $product->category->name : 'N/A',
                    $product->quantity,
                    $product->unit,
                    number_format($product->unit_price, 2),
                    number_format($product->total_price, 2),
                    ucfirst($product->status),
                    $product->max_stock ?? 'N/A',
                    $product->min_stock ?? '10',
                    $product->expiry_date ? $product->expiry_date->format('Y-m-d') : 'N/A',
                    $product->barcode ?? 'N/A',
                    $product->created_at->format('Y-m-d H:i:s')
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function restockExport()
    {
        $query = Product::with('category')
            ->where(function ($q) {
                $q->where('status', 'low')
                  ->orWhere('status', 'out')
                  ->orWhere('quantity', '<=', 0)
                  ->orWhereRaw('quantity <= COALESCE(min_stock, 10)');
            });
        if (session('user_role') === 'Manager') {
            $query->where('user_id', session('user_id'));
        }
        $products = $query->orderBy('quantity', 'asc')->get();

        $filename = 'restock_order_list_' . date('Y-m-d') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function() use ($products) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            
            fputcsv($file, [
                'ID',
                'Barcode',
                'Product Name',
                'Category',
                'Current Stock',
                'Unit',
                'Status',
                'Min Stock',
                'Max Stock',
                'Suggested Restock Qty',
                'Unit Price (₱)',
                'Estimated Cost (₱)',
                'Expiry Date'
            ]);

            $totalSuggestedQty = 0;
            $totalEstimatedCost = 0.0;

            foreach ($products as $product) {
                $min = $product->min_stock ?: 10;
                $max = $product->max_stock ?: ($min * 3);
                $suggested = max(0, $max - $product->quantity);
                $cost = $suggested * (float) $product->unit_price;

                $totalSuggestedQty += $suggested;
                $totalEstimatedCost += $cost;

                $statusLabel = match($product->status) {
                    'out' => 'Out of Stock',
                    'low' => 'Low Stock',
                    'medium' => 'Medium Stock',
                    default => ucfirst($product->status),
                };

                fputcsv($file, [
                    $product->id,
                    $product->barcode ?? 'N/A',
                    $product->name,
                    $product->category ? $product->category->name : 'N/A',
                    $product->quantity,
                    $product->unit,
                    $statusLabel,
                    $min,
                    $product->max_stock ?? $max,
                    $suggested,
                    number_format((float) $product->unit_price, 2),
                    number_format($cost, 2),
                    $product->expiry_date ? $product->expiry_date->format('Y-m-d') : 'N/A'
                ]);
            }

            // Summary Totals Row
            fputcsv($file, []);
            fputcsv($file, [
                'TOTAL',
                '',
                count($products) . ' item(s) to restock',
                '',
                '',
                '',
                '',
                '',
                '',
                $totalSuggestedQty,
                '',
                number_format($totalEstimatedCost, 2),
                ''
            ]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}


