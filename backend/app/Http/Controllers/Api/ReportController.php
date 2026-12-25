<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{
    /**
     * Reports for the mobile app, with the same Sale-based figures as the
     * combined web Reports page: totals and per-product aggregates come
     * from COMPLETED Sale records and their SaleItem lines (revenue = the
     * subtotal actually charged), not from stock_out transactions — so
     * waste and shelf-audit adjustments no longer count as sales, and the
     * numbers reconcile with the sales history.
     *
     * Adds a per-cashier audit summary (perCashier) and an optional
     * ?cashier_id= filter (Admin/Manager) that scopes every figure to the
     * one cashier being audited. A Manager's figures only cover their own
     * store's salespeople; Admin sees all stores.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!in_array($user?->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Administrators and Managers can view reports.'
            ], 403);
        }

        $period = $request->get('period', 'daily');

        $startDate = match($period) {
            'daily' => Carbon::today(),
            // Calendar periods, matching the web Reports page (PR #4):
            // previously these were rolling subWeek()/subMonth() windows,
            // so the API and the web disagreed about the same period.
            'weekly' => Carbon::now()->startOfWeek(),
            'monthly' => Carbon::now()->startOfMonth(),
            default => Carbon::today(),
        };

        // Store scope: a Manager only audits their own store's users.
        $storeUserIds = null;
        if ($user->role === 'Manager') {
            $storeUserIds = User::where('id', $user->id)
                ->orWhere('created_by', $user->id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $cashierId = $request->filled('cashier_id') ? (int) $request->input('cashier_id') : null;

        $applyScope = function ($query, string $userColumn) use ($storeUserIds, $cashierId) {
            if ($storeUserIds !== null) {
                $query->whereIn($userColumn, $storeUserIds ?: [0]);
            }
            if ($cashierId) {
                $query->where($userColumn, $cashierId);
            }
            return $query;
        };

        // Completed sales in the period, in scope.
        $completedSales = $applyScope(
            Sale::query()->where('status', 'completed')->where('created_at', '>=', $startDate),
            'user_id'
        );

        $totalRevenue = (float) (clone $completedSales)->sum('total_amount');

        // Per-product aggregates from the sale lines themselves.
        $itemQuery = $applyScope(
            SaleItem::query()
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->where('sales.status', 'completed')
                ->where('sales.created_at', '>=', $startDate),
            'sales.user_id'
        );

        $mapAggregate = function ($item) {
            $item->total_sold = (int) $item->total_sold;
            $item->revenue = (float) $item->revenue;
            if (isset($item->transaction_count)) {
                $item->transaction_count = (int) $item->transaction_count;
            }
            return $item;
        };

        $topProducts = (clone $itemQuery)
            ->select(
                'sale_items.product_id',
                DB::raw('SUM(sale_items.quantity) as total_sold'),
                DB::raw('SUM(sale_items.subtotal) as revenue')
            )
            ->groupBy('sale_items.product_id')
            ->orderByDesc(DB::raw('SUM(sale_items.quantity)'))
            ->take(5)
            ->with('product.category')
            ->get()
            ->map($mapAggregate);

        $detailedSales = (clone $itemQuery)
            ->select(
                'sale_items.product_id',
                DB::raw('SUM(sale_items.quantity) as total_sold'),
                DB::raw('SUM(sale_items.subtotal) as revenue'),
                DB::raw('COUNT(DISTINCT sale_items.sale_id) as transaction_count')
            )
            ->groupBy('sale_items.product_id')
            ->orderByDesc(DB::raw('SUM(sale_items.quantity)'))
            ->with('product.category')
            ->get()
            ->map($mapAggregate);

        // Per-cashier audit overview for the store (not narrowed by the
        // cashier_id filter — it is the list a manager audits from).
        $perCashierBase = Sale::query()->where('created_at', '>=', $startDate);
        if ($storeUserIds !== null) {
            $perCashierBase->whereIn('user_id', $storeUserIds ?: [0]);
        }

        $perCashier = $perCashierBase
            ->select(
                'user_id',
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count"),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN total_amount ELSE 0 END) as total_revenue"),
                DB::raw("SUM(CASE WHEN status = 'voided' THEN 1 ELSE 0 END) as voided_count")
            )
            ->groupBy('user_id')
            ->with('user')
            ->get()
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'cashier_name' => $row->user?->name ?? 'Unknown user',
                'cashier_role' => $row->user?->role ?? '',
                'completed_count' => (int) $row->completed_count,
                'total_revenue' => (float) $row->total_revenue,
                'voided_count' => (int) $row->voided_count,
            ])
            ->sortByDesc('total_revenue')
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'data' => [
                'totalRevenue' => $totalRevenue,
                'topProducts' => $topProducts,
                'detailedSales' => $detailedSales,
                'perCashier' => $perCashier,
            ]
        ]);
    }
}
