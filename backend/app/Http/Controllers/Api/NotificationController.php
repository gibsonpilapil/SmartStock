<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;

class NotificationController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        // Members do not manage store inventory; return empty
        if ($user?->role === 'Member') {
            return response()->json([
                'success' => true,
                'data' => []
            ]);
        }

        $notifications = [];

        // 1. Low stock & Out of stock alerts — scoped to the caller's store
        $lowStockProducts = Product::forUser($user)
            ->where(function ($q) {
                $q->where('status', 'low')->orWhere('status', 'out');
            })
            ->with('category')
            ->orderBy('quantity', 'asc')
            ->get();

        foreach ($lowStockProducts as $product) {
            $notifications[] = [
                'id' => 'low_stock_' . $product->id,
                'type' => 'low_stock',
                'title' => $product->status == 'out' ? 'Out of Stock' : 'Low Stock Alert',
                'message' => $product->name . ' is ' . ($product->status == 'out' ? 'OUT OF STOCK' : 'running low') . ' (' . $product->quantity . ' ' . ($product->unit ?? 'pcs') . ' left)',
                'time' => $product->updated_at ? $product->updated_at->diffForHumans() : 'Recently',
                'icon' => $product->status == 'out' ? 'alert-circle' : 'warning-outline',
                'priority' => $product->status == 'out' ? 'high' : 'medium',
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $product->quantity,
                'category' => $product->category->name ?? 'Uncategorized',
                'created_at' => $product->updated_at ? $product->updated_at->toISOString() : now()->toISOString(),
            ];
        }

        // 2. Expiring soon & Expired product alerts (within 7 days or past expiry)
        $expiringProducts = Product::forUser($user)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', today()->addDays(7))
            ->with('category')
            ->orderBy('expiry_date', 'asc')
            ->get();

        foreach ($expiringProducts as $product) {
            $days = $product->days_to_expiry ?? 0;
            $isExpired = $days < 0;
            $expiryMessage = $isExpired 
                ? "{$product->name} expired " . abs($days) . " day(s) ago"
                : ($days === 0 ? "{$product->name} expires today" : "{$product->name} expires in {$days} day(s)");

            $notifications[] = [
                'id' => 'expiring_' . $product->id,
                'type' => 'expiring',
                'title' => $isExpired ? 'Product Expired' : 'Expiring Soon',
                'message' => $expiryMessage,
                'time' => 'Expiry Alert',
                'icon' => 'time-outline',
                'priority' => ($isExpired || $days <= 2) ? 'high' : 'medium',
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $product->quantity,
                'category' => $product->category->name ?? 'Uncategorized',
                'created_at' => $product->updated_at ? $product->updated_at->toISOString() : now()->toISOString(),
            ];
        }

        // Sort by created_at descending
        usort($notifications, function($a, $b) {
            return $b['created_at'] <=> $a['created_at'];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'count' => count($notifications),
                'notifications' => $notifications,
            ]
        ]);
    }

    public function count(\Illuminate\Http\Request $request)
    {
        if ($request->user()?->role === 'Member') {
            return response()->json([
                'success' => true,
                'data' => [
                    'count' => 0,
                    'low_stock_count' => 0,
                    'expiring_count' => 0,
                ]
            ]);
        }

        $lastRead = $request->get('last_read');

        $lowStockQuery = Product::forUser($request->user())->where(function ($q) {
            $q->where('status', 'low')->orWhere('status', 'out');
        });

        $expiringQuery = Product::forUser($request->user())->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', today()->addDays(7));

        if ($lastRead) {
            try {
                $lastReadCarbon = \Carbon\Carbon::parse($lastRead);
                $lowStockQuery->where('updated_at', '>', $lastReadCarbon);
                $expiringQuery->where('updated_at', '>', $lastReadCarbon);
            } catch (\Exception $e) {
                // Ignore parse errors
            }
        }

        $lowStockCount = $lowStockQuery->count();
        $expiringCount = $expiringQuery->count();
        $totalCount = $lowStockCount + $expiringCount;

        return response()->json([
            'success' => true,
            'data' => [
                'count' => $totalCount,
                'low_stock_count' => $lowStockCount,
                'expiring_count' => $expiringCount,
            ]
        ]);
    }

    public function markAllAsRead(\Illuminate\Http\Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => 'Notifications marked as read',
            'data' => [
                'last_read_at' => now()->toISOString()
            ]
        ]);
    }
}