<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\POSController as BasePOSController;
use App\Models\Sale;
use Illuminate\Http\Request;

class POSController extends Controller
{
    protected BasePOSController $basePOS;

    public function __construct()
    {
        $this->basePOS = new BasePOSController();
    }

    /**
     * Process checkout via mobile Sanctum API.
     */
    public function checkout(Request $request)
    {
        return $this->basePOS->checkout($request);
    }

    /**
     * Get recent sales list for cashier shift or store review.
     */
    public function sales(Request $request)
    {
        $user = $request->user();
        if (!in_array($user?->role, ['Admin', 'Manager', 'Cashier', 'Staff', 'Member'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        $query = Sale::with(['items', 'user'])->latest();

        if (in_array($user->role, ['Cashier', 'Staff'])) {
            // Each cashier's sales are their own audit: they only ever see
            // the sales they personally rang up.
            $query->where('user_id', $user->id);
            if ($request->boolean('today')) {
                $query->whereDate('created_at', today());
            }
        } elseif ($user->role === 'Member') {
            $query->where('member_id', $user->member?->id ?? 0);
        } elseif (in_array($user->role, ['Admin', 'Manager'])) {
            // Per-cashier audit: a Manager audits one cashier of their own
            // store via ?cashier_id= (Admin may audit any cashier).
            if ($user->role === 'Manager') {
                $query->whereHas('user', function ($uq) use ($user) {
                    $uq->where('id', $user->id)->orWhere('created_by', $user->id);
                });
            }
            if ($request->filled('cashier_id')) {
                $query->where('user_id', (int) $request->input('cashier_id'));
            }
        }

        if ($request->search) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('invoice_no', 'like', "%{$s}%")
                  ->orWhere('customer_name', 'like', "%{$s}%");
            });
        }

        $sales = $query->limit(50)->get();

        return response()->json([
            'success' => true,
            'data' => $sales,
        ]);
    }

    /**
     * Get single sale detail with items.
     */
    public function sale(Request $request, Sale $sale)
    {
        $role = $request->user()?->role;
        if (!in_array($role, ['Admin', 'Manager', 'Cashier', 'Staff', 'Member'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        // Cashiers/Staff may only view their own sales.
        if (in_array($role, ['Cashier', 'Staff']) && $sale->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.'
            ], 403);
        }

        // Managers may only view sales rung up in their own store.
        if ($role === 'Manager') {
            $saleStoreOwnerId = $sale->user?->getStoreOwnerId();
            if ($saleStoreOwnerId === null || (int) $saleStoreOwnerId !== (int) $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Access denied.'
                ], 403);
            }
        }

        // Members may only view their own purchases.
        if ($role === 'Member') {
            $memberId = $request->user()->member?->id;
            if (!$memberId || (int) $sale->member_id !== (int) $memberId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Access denied.'
                ], 403);
            }
        }

        $sale->load(['items.product', 'user']);

        return response()->json([
            'success' => true,
            'data' => $sale,
        ]);
    }

    /**
     * Void a completed sale and restore stock (mobile Sanctum API).
     * Delegates to the base controller which enforces the Admin/Manager gate.
     */
    public function void(Request $request, Sale $sale)
    {
        return $this->basePOS->void($request, $sale);
    }
}
