<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\Product;
use App\Services\PushNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        if (!in_array($user->role, ['Admin', 'Manager', 'Cashier', 'Staff'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        $query = Transaction::with(['product', 'user'])
            ->orderBy('created_at', 'desc');

        if ($user->role !== 'Admin') {
            $storeOwnerId = $user->getStoreOwnerId();
            if ($storeOwnerId) {
                $query->whereHas('product', function ($pq) use ($storeOwnerId) {
                    $pq->where('user_id', $storeOwnerId);
                });
            }
        }

        $transactions = $query->get();

        return response()->json([
            'success' => true,
            'data' => $transactions
        ]);
    }

    public function store(Request $request)
    {
        if (!in_array(auth()->user()->role, ['Admin', 'Manager', 'Cashier', 'Staff'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Administrators, Managers, Cashiers, and Staff can record stock transactions.'
            ], 403);
        }

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:stock_in,stock_out',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        $product = Product::findOrFail($validated['product_id']);

        if (auth()->user()->role !== 'Admin' && !$product->belongsToStoreOf(auth()->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. You can only record transactions for your store\'s products.'
            ], 403);
        }

        if ($validated['type'] === 'stock_out' && $product->quantity < $validated['quantity']) {
            return response()->json([
                'success' => false,
                'message' => 'Insufficient stock available'
            ], 400);
        }

        // Capture quantity BEFORE the transaction mutates it
        $oldQuantity = $product->quantity;

        // Wrap stock mutation + transaction record in a transaction so a partial
        // failure (e.g. product save error) cannot leave inventory inconsistent.
        // The product row is locked and re-read inside the transaction: the
        // unlocked read above can race a concurrent checkout or stock movement
        // and oversell or lose an update. The status recompute is also saved
        // with the quantity now (updateStatus() only mutates in memory, and
        // the old order saved BEFORE calling it, dropping the new status).
        $lockedOldQuantity = null;
        $result = DB::transaction(function () use ($validated, $product, $request, &$lockedOldQuantity) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            $lockedOldQuantity = $locked->quantity;

            if ($validated['type'] === 'stock_out' && $locked->quantity < $validated['quantity']) {
                return null; // insufficient stock under lock
            }

            $transaction = Transaction::create([
                'product_id' => $validated['product_id'],
                'user_id' => $request->user()->id,
                'type' => $validated['type'],
                'quantity' => $validated['quantity'],
                'notes' => $validated['notes'],
            ]);

            if ($validated['type'] === 'stock_in') {
                $locked->quantity += $validated['quantity'];
            } else {
                $locked->quantity -= $validated['quantity'];
            }

            $locked->updateStatus();
            $locked->save();

            return [$transaction, $locked];
        });

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => 'Insufficient stock available'
            ], 400);
        }

        [$transaction, $product] = $result;
        $oldQuantity = $lockedOldQuantity ?? $oldQuantity;

        \App\Helpers\ActivityLogger::log(
            $validated['type'],
            'Transaction',
            $transaction->id,
            ($validated['type'] === 'stock_in' ? 'Stock In (+' : 'Stock Out (-') . "{$validated['quantity']} {$product->unit}) for '{$product->name}'" . ($validated['notes'] ? " [Notes: {$validated['notes']}]" : ""),
            null,
            $request->user()->id
        );

        // Fire push notification IF stock status transitioned into low/out
        PushNotificationService::checkAndNotifyStockTransition($product, $oldQuantity);

        $transaction->load(['product', 'user']);

        return response()->json([
            'success' => true,
            'message' => 'Transaction completed successfully',
            'data' => $transaction
        ], 201);
    }

    public function show(Request $request, Transaction $transaction)
    {
        $user = $request->user();
        if (!in_array($user?->role, ['Admin', 'Manager', 'Cashier'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        // Cashiers may only view their own transactions.
        if ($user->role === 'Cashier' && $transaction->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        // Managers may only view transactions for their own store's products.
        if ($user->role === 'Manager' && (int) ($transaction->product?->user_id ?? 0) !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        $transaction->load(['product', 'user']);

        return response()->json([
            'success' => true,
            'data' => $transaction
        ]);
    }
}
