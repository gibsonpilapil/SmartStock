<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Product;
use App\Models\Transaction;
use App\Helpers\ActivityLogger;
use App\Services\PushNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PurchaseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        if (!in_array($user?->role, ['Admin', 'Manager', 'Cashier', 'Staff'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        $query = Purchase::with(['user:id,name,role', 'items.product:id,name,unit,quantity,category_id'])
            ->orderBy('purchase_date', 'desc')
            ->orderBy('id', 'desc');

        // Tenant scoping: non-Admin users only see purchases recorded by
        // their own store's users (the store owner + staff under them).
        // Admin's getStoreOwnerId() is null -> unscoped.
        $storeOwnerId = $user->getStoreOwnerId();
        if ($storeOwnerId !== null) {
            $query->whereHas('user', function ($uq) use ($storeOwnerId) {
                $uq->where('id', $storeOwnerId)->orWhere('created_by', $storeOwnerId);
            });
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('supplier', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhereHas('items.product', function ($pq) use ($search) {
                      $pq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $purchases = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $purchases->items(),
            'meta' => [
                'current_page' => $purchases->currentPage(),
                'last_page' => $purchases->lastPage(),
                'total' => $purchases->total(),
            ]
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!in_array($user?->role, ['Admin', 'Manager', 'Cashier', 'Staff'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only authorized staff can record purchases.'
            ], 403);
        }

        $validated = $request->validate([
            'supplier' => 'nullable|string|max:255',
            'purchase_date' => 'required|date',
            'other_costs' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.cost_per_unit' => 'required|numeric|min:0',
        ]);

        // Tenant scoping: every purchased product must belong to the
        // caller's store — otherwise one store could inflate (or deflate)
        // another store's inventory through the purchase/stock-in flow.
        if ($user->role !== 'Admin') {
            foreach ($validated['items'] as $item) {
                $p = Product::find($item['product_id']);
                if ($p && !$p->belongsToStoreOf($user)) {
                    return response()->json([
                        'success' => false,
                        'message' => "Access denied. Product '{$p->name}' does not belong to your store."
                    ], 403);
                }
            }
        }

        $purchase = DB::transaction(function () use ($validated, $user) {
            $otherCosts = floatval($validated['other_costs'] ?? 0);
            $itemsTotal = 0;

            foreach ($validated['items'] as $item) {
                $itemsTotal += floatval($item['quantity']) * floatval($item['cost_per_unit']);
            }

            $totalCost = $itemsTotal + $otherCosts;

            $purchase = Purchase::create([
                'user_id' => $user->id,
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

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $qty,
                    'cost_per_unit' => $costPerUnit,
                    'subtotal' => $subtotal,
                ]);

                // Update product stock and status
                $product = Product::lockForUpdate()->find($item['product_id']);
                if (!$product) {
                    // Validation already rejects soft-deleted products; this
                    // guards a delete racing the purchase so the transaction
                    // rolls back instead of dereferencing null (HTTP 500).
                    throw new \RuntimeException('A product in this purchase is no longer available.');
                }
                $oldQuantity = $product->quantity;
                $product->quantity += $qty;
                $product->updateStatus();
                $product->save();

                // Create stock_in transaction record
                $supplierInfo = !empty($validated['supplier']) ? " from {$validated['supplier']}" : "";
                Transaction::create([
                    'product_id' => $product->id,
                    'user_id' => $user->id,
                    'type' => 'stock_in',
                    'quantity' => $qty,
                    'notes' => "Purchase #{$purchase->id}{$supplierInfo}" . (!empty($validated['notes']) ? " - {$validated['notes']}" : ""),
                ]);

                // Check and notify stock transition
                PushNotificationService::checkAndNotifyStockTransition($product, $oldQuantity);
            }

            return $purchase;
        });

        ActivityLogger::log(
            'create',
            'Purchase',
            $purchase->id,
            "Recorded purchase #{$purchase->id} with " . count($validated['items']) . " item(s)" . (!empty($validated['supplier']) ? " from '{$validated['supplier']}'" : "") . " (Total: ₱" . number_format($purchase->total_cost, 2) . ")",
            null,
            $user->id
        );

        $purchase->load(['user:id,name,role', 'items.product:id,name,unit,quantity,category_id']);

        return response()->json([
            'success' => true,
            'message' => 'Purchase recorded and inventory updated successfully',
            'data' => $purchase
        ], 201);
    }
}
