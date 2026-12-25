<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\Category;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        if (!in_array($request->user()->role, ['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Only Administrators and Managers can view dashboard metrics.'
            ], 403);
        }

        $user = $request->user();
        $productQuery = Product::forUser($user);

        $totalItems = (clone $productQuery)->sum('quantity') ?? 0;
        $itemsStockOut = (clone $productQuery)->where('status', 'out')->count();
        
        $todayTxQuery = Transaction::where('type', 'stock_in')
            ->whereDate('created_at', today());
        if ($user->role === 'Manager') {
            $todayTxQuery->whereHas('product', function ($pq) use ($user) {
                $pq->where('user_id', $user->id);
            });
        }
        $todayStockIn = $todayTxQuery->count();

        $totalValue = (clone $productQuery)->selectRaw('SUM(quantity * unit_price) as total')
            ->value('total') ?? 0;

        $lowStockProducts = (clone $productQuery)->where(function ($q) {
            $q->where('status', 'low')->orWhere('status', 'out');
        })
            ->with('category')
            ->get();

        // Products that are expired or expiring within the next 7 days
        $expiringSoon = (clone $productQuery)->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', today()->addDays(7))
            ->count();

        // User's own shift metrics
        $myTodayTransactions = Transaction::where('user_id', $user->id)
            ->whereDate('created_at', today())
            ->get();

        $recentTxQuery = Transaction::with(['product', 'user'])
            ->orderBy('created_at', 'desc');
        if ($user->role === 'Manager') {
            $recentTxQuery->whereHas('product', function ($pq) use ($user) {
                $pq->where('user_id', $user->id);
            });
        }
        $recentTransactions = $recentTxQuery->take(15)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => [
                    'total_items' => $totalItems,
                    'total_value' => (float) $totalValue,
                    'items_stock_out' => $itemsStockOut,
                    'today_stock_in' => $todayStockIn,
                    'low_stock_count' => $lowStockProducts->count(),
                    'expiring_soon' => $expiringSoon,
                    'my_today_transactions_count' => $myTodayTransactions->count(),
                    'my_today_items_transacted' => $myTodayTransactions->sum('quantity'),
                ],
                'low_stock_products' => $lowStockProducts,
                'recent_transactions' => $recentTransactions
            ]
        ]);
    }
}