<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Transaction;
use App\Helpers\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    /**
     * Gate: Manager can only view and manage products they created / in their store.
     */
    private function ensureProductOwnership(Request $request, Product $product): ?\Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 401);
        }
        if ($user->role === 'Admin') {
            return null;
        }
        if (!$product->belongsToStoreOf($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. You can only manage your own store\'s products.'
            ], 403);
        }
        return null;
    }

    public function index(Request $request)
    {
        $products = Product::forUser($request->user())->with('category')->get();
        
        return response()->json([
            'success' => true,
            'data' => $products
        ]);
    }

    public function store(Request $request)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Managers and Administrators can create products.'
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'quantity' => 'required|integer|min:0',
            'unit_price' => 'required|numeric|min:0|max:999999.99',
            'unit' => 'required|string',
            'max_stock' => 'nullable|integer|min:1|max:999999',
            'min_stock' => 'nullable|integer|min:0|max:999999',
            'expiry_date' => 'nullable|date',
            // No global unique rule: barcode uniqueness is per store, and a
            // barcode/name that already exists in the caller's own store is
            // merged below instead of being rejected or duplicated.
            'barcode' => 'nullable|string|max:64',
        ]);

        // Same cross-field rule the web ValidationService enforces.
        if (isset($validated['min_stock'], $validated['max_stock']) && $validated['min_stock'] > $validated['max_stock']) {
            throw ValidationException::withMessages([
                'min_stock' => 'Minimum stock cannot be greater than maximum stock.',
            ]);
        }

        $validated['user_id'] = $request->user()->id;

        // Duplicate merge: if this store already has a product with the same
        // barcode (checked first, it is the stronger identifier) or the same
        // name (case-insensitive), add the incoming quantity to that product
        // instead of creating a separate duplicate product.
        $existing = $this->findExistingStoreProduct(
            $validated['user_id'],
            $validated['barcode'] ?? null,
            $validated['name']
        );

        if ($existing) {
            return $this->mergeIntoExistingProduct($request, $existing, $validated);
        }

        $product = Product::create($validated);
        $product->updateStatus();
        $product->save();

        // Record the opening stock in the stock movement ledger so a new
        // product's initial quantity appears in Stock Logs.
        if ($product->quantity > 0) {
            Transaction::create([
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'type' => 'stock_in',
                'quantity' => $product->quantity,
                'notes' => 'Initial stock (new product)',
            ]);
        }

        $product->load('category');

        ActivityLogger::log('create', 'Product', $product->id, "Created product '{$product->name}' via Mobile API", null, $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully',
            'data' => $product
        ], 201);
    }

    /**
     * Find a product already in the given store (products.user_id) with the
     * same barcode or the same name. Barcode wins when both would match
     * different products. Returns null when there is no duplicate.
     */
    private function findExistingStoreProduct(int $storeOwnerId, ?string $barcode, string $name): ?Product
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

    /**
     * Merge a duplicate product-create into the existing product: add the
     * incoming quantity, record it as stock_in in Stock Logs, and return the
     * existing product. The existing product's name, price, category and
     * other details are kept; the only detail adopted from the incoming
     * request is the barcode, and only when the existing product has none.
     */
    private function mergeIntoExistingProduct(Request $request, Product $existing, array $validated)
    {
        $addedQuantity = (int) ($validated['quantity'] ?? 0);
        $matchedBy = !empty($validated['barcode']) && $existing->barcode === trim($validated['barcode'])
            ? 'barcode'
            : 'name';

        $wasTrashed = $existing->trashed();

        $product = DB::transaction(function () use ($request, $existing, $validated, $addedQuantity, $matchedBy) {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($existing->id);

            // Revive a soft-deleted match: restoring keeps the same row (and
            // its barcode reservation) instead of inserting a colliding one.
            if ($product->trashed()) {
                $product->restore();
            }

            if (empty($product->barcode) && !empty($validated['barcode'])) {
                $product->barcode = $validated['barcode'];
            }

            $product->quantity += $addedQuantity;
            $product->updateStatus();
            $product->save();

            if ($addedQuantity > 0) {
                Transaction::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'type' => 'stock_in',
                    'quantity' => $addedQuantity,
                    'notes' => "Restock via duplicate product add (same {$matchedBy})",
                ]);
            }

            return $product;
        });

        $product->load('category');

        ActivityLogger::log('update', 'Product', $product->id, "Added {$addedQuantity} {$product->unit} to existing product '{$product->name}' via Mobile API (duplicate {$matchedBy} on create — merged instead of creating a duplicate)" . ($wasTrashed ? '; restored a previously deleted product' : ''), null, $request->user()->id);

        $message = $wasTrashed
            ? "Product was previously deleted (same {$matchedBy}) — restored it and added {$addedQuantity} to '{$product->name}' instead of creating a duplicate"
            : "Product already exists (same {$matchedBy}) — added {$addedQuantity} to '{$product->name}' instead of creating a duplicate";

        return response()->json([
            'success' => true,
            'merged' => true,
            'restored' => $wasTrashed,
            'message' => $message,
            'data' => $product
        ], 200);
    }

    public function show(Request $request, Product $product)
    {
        if ($response = $this->ensureProductOwnership($request, $product)) {
            return $response;
        }

        $product->load('category', 'transactions.user');
        
        return response()->json([
            'success' => true,
            'data' => $product
        ]);
    }

    public function update(Request $request, Product $product)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Managers and Administrators can update products.'
            ], 403);
        }

        if ($response = $this->ensureProductOwnership($request, $product)) {
            return $response;
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'category_id' => 'sometimes|exists:categories,id',
            'quantity' => 'sometimes|integer|min:0',
            'unit_price' => 'sometimes|numeric|min:0|max:999999.99',
            'unit' => 'sometimes|string',
            'max_stock' => 'nullable|integer|min:1|max:999999',
            'min_stock' => 'nullable|integer|min:0|max:999999',
            'expiry_date' => 'nullable|date',
            // Barcode only has to be unique within the product's own store,
            // matching the composite unique index on (user_id, barcode).
            // NOTE: trashed rows still count here on purpose — the DB
            // composite unique index reserves a soft-deleted product's
            // barcode, so letting validation pass would turn a clean 422
            // into a 500 at write time. (The create path handles this by
            // reviving the trashed row instead — PR #10.)
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->where('user_id', $product->user_id)->ignore($product->id)],
        ]);

        // Same cross-field rule the web ValidationService enforces,
        // evaluated against the product's effective (merged) values.
        $effectiveMin = $validated['min_stock'] ?? $product->min_stock;
        $effectiveMax = $validated['max_stock'] ?? $product->max_stock;
        if ($effectiveMin !== null && $effectiveMax !== null && $effectiveMin > $effectiveMax) {
            throw ValidationException::withMessages([
                'min_stock' => 'Minimum stock cannot be greater than maximum stock.',
            ]);
        }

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
                'user_id' => $request->user()->id,
                'type' => $quantityDelta > 0 ? 'stock_in' : 'stock_out',
                'quantity' => abs($quantityDelta),
                'notes' => '[Product Edit] Quantity adjustment: ' . ($quantityDelta > 0 ? "+{$quantityDelta}" : "{$quantityDelta}"),
            ]);
        }

        $product->load('category');

        ActivityLogger::log('update', 'Product', $product->id, "Updated product '{$product->name}' via Mobile API", [
            'old' => $oldValues,
            'new' => $product->only(['name', 'quantity', 'unit_price', 'min_stock', 'max_stock', 'expiry_date', 'barcode'])
        ], $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully',
            'data' => $product
        ]);
    }

    public function destroy(Request $request, Product $product)
    {
        // Aligned with the web portal: Admins have view-only access to
        // store catalogs; only the store's Manager deletes products.
        if ($request->user()->role !== 'Manager') {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Managers can delete products.'
            ], 403);
        }

        if ($response = $this->ensureProductOwnership($request, $product)) {
            return $response;
        }

        $productName = $product->name;
        $productId = $product->id;
        $product->delete();

        ActivityLogger::log('delete', 'Product', $productId, "Deleted product '{$productName}' via Mobile API", null, $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully'
        ]);
    }

    public function lowStock(Request $request)
    {
        $products = Product::forUser($request->user())
            ->where(function ($q) {
                $q->where('status', 'low')
                  ->orWhere('status', 'out');
            })
            ->with('category')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $products
        ]);
    }

    /**
     * Look up a product by scanned barcode in the user's store.
     * Order: exact match -> match ignoring leading zeros -> 404.
     */
    public function barcode(Request $request, string $code)
    {
        $code = trim($code);

        if ($code === '') {
            return response()->json([
                'success' => false,
                'message' => 'Barcode must not be empty',
            ], 422);
        }

        $query = Product::forUser($request->user())->with('category');

        $product = (clone $query)->where('barcode', $code)->first();

        // Retry without leading zeros (scanners sometimes pad codes)
        if (!$product) {
            $stripped = ltrim($code, '0');
            if ($stripped !== '' && $stripped !== $code) {
                $product = (clone $query)->where('barcode', $stripped)->first();
            }
        }

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'No product found for barcode: ' . $code,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $product
        ]);
    }

    /**
     * Products that are expired or expiring within 7 days.
     */
    public function expiring(Request $request)
    {
        $products = Product::forUser($request->user())
            ->with('category')
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', today()->addDays(7))
            ->orderBy('expiry_date', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $products
        ]);
    }

    public function audit(Request $request, Product $product)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Only Managers and Administrators can perform inventory count audits.'
            ], 403);
        }

        if ($response = $this->ensureProductOwnership($request, $product)) {
            return $response;
        }

        $validated = $request->validate([
            'physical_count' => 'required|integer|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        $physicalCount = $validated['physical_count'];

        // Adjust under a row lock: the system count, the ledger entry and
        // the log line all derive from the LOCKED quantity, so a concurrent
        // sale or stock movement cannot skew the discrepancy — and the
        // recomputed status is saved with the quantity.
        [$oldCount, $delta] = DB::transaction(function () use ($product, $physicalCount, $validated, $request) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            $oldCount = $locked->quantity;
            $delta = $physicalCount - $oldCount;

            if ($delta !== 0) {
                Transaction::create([
                    'product_id' => $locked->id,
                    'user_id' => $request->user()->id,
                    'type' => $delta > 0 ? 'stock_in' : 'stock_out',
                    'quantity' => abs($delta),
                    'notes' => '[Shelf Audit] Discrepancy Adjustment: ' . ($delta > 0 ? "+{$delta}" : "{$delta}") . ($validated['notes'] ? " ({$validated['notes']})" : ''),
                ]);

                $locked->quantity = $physicalCount;
                $locked->updateStatus();
                $locked->save();
            }

            return [$oldCount, $delta];
        });

        $product->refresh(); // response + log read the persisted quantity/status

        ActivityLogger::log(
            'audit',
            'Product',
            $product->id,
            "Physical Count Audit for '{$product->name}': System {$oldCount} -> Physical {$physicalCount} (Diff: {$delta})",
            ['old_quantity' => $oldCount, 'new_quantity' => $physicalCount, 'delta' => $delta],
            $request->user()->id
        );

        $product->load('category');

        return response()->json([
            'success' => true,
            'message' => $delta === 0 ? 'Count verified with 0 discrepancy.' : "Adjusted stock by {$delta} {$product->unit}.",
            'data' => [
                'product' => $product,
                'discrepancy' => $delta,
                'system_count' => $oldCount,
                'physical_count' => $physicalCount,
            ]
        ]);
    }

    public function waste(Request $request, Product $product)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Only Managers and Administrators can log discarded stock/waste.'
            ], 403);
        }

        if ($response = $this->ensureProductOwnership($request, $product)) {
            return $response;
        }

        $validated = $request->validate([
            'quantity' => 'required|integer|min:1|max:' . max(1, $product->quantity),
            'reason' => 'required|string|max:255',
        ]);

        $qty = $validated['quantity'];
        $reason = $validated['reason'];

        DB::transaction(function () use ($product, $qty, $reason, $request) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);

            Transaction::create([
                'product_id' => $locked->id,
                'user_id' => $request->user()->id,
                'type' => 'stock_out',
                'quantity' => $qty,
                'notes' => "[Waste / Discard] {$reason}",
            ]);

            $locked->quantity = max(0, $locked->quantity - $qty);
            $locked->updateStatus();
            $locked->save();
        });

        $product->refresh();

        ActivityLogger::log('waste', 'Product', $product->id, "Logged {$qty} {$product->unit} of '{$product->name}' as Waste ({$reason})", null, $request->user()->id);

        $product->load('category');

        return response()->json([
            'success' => true,
            'message' => "Successfully logged {$qty} {$product->unit} as waste.",
            'data' => $product
        ]);
    }

    public function restockList(Request $request)
    {
        $products = Product::forUser($request->user())
            ->with('category')
            ->where(function ($q) {
                $q->where('status', 'low')
                  ->orWhere('status', 'out')
                  ->orWhereRaw('quantity <= min_stock');
            })
            ->orderBy('quantity', 'asc')
            ->get()
            ->map(function ($p) {
                $min = $p->min_stock ?: 10;
                $max = $p->max_stock ?: ($min * 3);
                $suggested = max(0, $max - $p->quantity);
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'category' => $p->category ? $p->category->name : 'Uncategorized',
                    'quantity' => $p->quantity,
                    'unit' => $p->unit,
                    'min_stock' => $min,
                    'max_stock' => $p->max_stock,
                    'suggested_restock' => $suggested,
                    'unit_price' => $p->unit_price,
                    'estimated_cost' => $suggested * $p->unit_price,
                    'status' => $p->status,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $products
        ]);
    }
}
