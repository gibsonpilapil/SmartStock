<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\Category;
use App\Models\Sale;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $isManager = session('user_role') === 'Manager';
        $managerId = session('user_id');

        $productQuery = Product::query();
        if ($isManager) {
            $productQuery->where('user_id', $managerId);
        }

        $totalItems = (clone $productQuery)->sum('quantity') ?? 0;

        // Group status counts into a single SQL query
        $statusCounts = (clone $productQuery)->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $inStock = ($statusCounts['high'] ?? 0) + ($statusCounts['medium'] ?? 0);
        $lowStockItems = $statusCounts['low'] ?? 0;
        $outOfStock = $statusCounts['out'] ?? 0;

        // (Removed: $todayTransactions / $todayPosRevenue /
        // $todayPosInvoicesCount were computed and passed to the page for
        // a long time, but the Dashboard template never rendered them —
        // dead queries on every dashboard load.)

        // Efficient single-query category product count
        $categoriesData = Category::withCount(['products' => function ($pq) use ($isManager, $managerId) {
                if ($isManager) {
                    $pq->where('user_id', $managerId);
                }
            }])
            ->orderBy('name')
            ->get()
            ->map(function ($cat) {
                return [
                    'name' => $cat->name,
                    'count' => $cat->products_count,
                ];
            })
            ->toArray();

        $recentTxQuery = Transaction::with(['product', 'user'])
            ->orderBy('created_at', 'desc');
        if ($isManager) {
            $recentTxQuery->whereHas('product', function ($pq) use ($managerId) {
                $pq->where('user_id', $managerId);
            });
        }
        $recentTransactions = $recentTxQuery->take(5)->get();

        $userId = session('user_id');
        $userRole = session('user_role');

        // Cashier shift metrics
        $myTodayTransactions = Transaction::where('user_id', $userId)
            ->whereDate('created_at', today())
            ->get();
        $myTodayTransactionsCount = $myTodayTransactions->count();
        $myTodayItemsTransacted = $myTodayTransactions->sum('quantity');

        // Expiring soon count
        $expiringSoonCount = (clone $productQuery)->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', today()->addDays(7))
            ->count();

        // Top moving items
        $topProductsQuery = Transaction::select('product_id', DB::raw('SUM(quantity) as total_qty'))
            ->where('type', 'stock_out')
            ->whereDate('created_at', '>=', today()->subDays(30));
        if ($isManager) {
            $topProductsQuery->whereHas('product', function ($pq) use ($managerId) {
                $pq->where('user_id', $managerId);
            });
        }
        $topProducts = $topProductsQuery->groupBy('product_id')
            ->orderByDesc('total_qty')
            ->take(5)
            ->with('product')
            ->get();

        // Staff throughput (Admin: all stores; Manager: own store only —
        // scoped by product owner like the other Manager queries above)
        $staffActivityQuery = Transaction::select('user_id', DB::raw('COUNT(*) as txn_count'), DB::raw('SUM(quantity) as items_moved'))
            ->whereDate('created_at', '>=', today()->subDays(7));
        if ($isManager) {
            $staffActivityQuery->whereHas('product', function ($pq) use ($managerId) {
                $pq->where('user_id', $managerId);
            });
        }
        $staffActivity = $staffActivityQuery->groupBy('user_id')
            ->orderByDesc('txn_count')
            ->take(5)
            ->with('user')
            ->get();

        // Calculate total inventory value
        $totalValue = (clone $productQuery)->selectRaw('SUM(quantity * unit_price) as total')
            ->value('total') ?? 0;

        $stockStatus = [
            'in_stock' => (int) $inStock,
            'low_stock' => (int) $lowStockItems,
            'out_of_stock' => (int) $outOfStock,
        ];

        return Inertia::render('Dashboard', [
            'totalItems' => (int) $totalItems,
            'totalValue' => (float) $totalValue,
            'lowStockItems' => (int) $lowStockItems,
            'stockStatus' => $stockStatus,
            'categories' => $categoriesData,
            'recentTransactions' => $recentTransactions,
            'expiringSoonCount' => (int) $expiringSoonCount,
            'myTodayTransactionsCount' => (int) $myTodayTransactionsCount,
            'myTodayItemsTransacted' => (int) $myTodayItemsTransacted,
            'topProducts' => $topProducts,
            'staffActivity' => $staffActivity,
        ]);
    }
}