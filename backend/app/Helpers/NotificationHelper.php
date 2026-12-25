<?php

namespace App\Helpers;

use App\Models\Product;
use Carbon\Carbon;

class NotificationHelper
{
    /** Per-item read state (synthetic id => ISO timestamp), session-held. */
    private static function readMap(): array
    {
        return session('notifications_read_ids', []);
    }

    public static function getNotifications()
    {
        $notifications = [];

        // LOW STOCK ALERTS ONLY — scoped to the current session's store
        // (forUser resolves the user from the session; Admins see all).
        $lowStockProducts = Product::forUser()
            ->where(function ($q) {
                $q->where('status', 'low')->orWhere('status', 'out');
            })
            ->orderBy('quantity', 'asc')
            ->get();

        foreach ($lowStockProducts as $product) {
            $notifications[] = [
                'id' => 'low_stock_' . $product->id,
                'type' => 'low_stock',
                'title' => $product->status == 'out' ? 'Out of Stock' : 'Low Stock Alert',
                'message' => $product->name . ' is ' . ($product->status == 'out' ? 'OUT OF STOCK' : 'running low') . ' (' . $product->quantity . ' ' . ($product->unit ?? 'pcs') . ' left)',
                'time' => $product->updated_at ? $product->updated_at->diffForHumans() : 'Recently',
                'link' => route('products.show', $product->id),
                'icon' => $product->status == 'out' ? 'alert-circle' : 'warning-outline',
                'priority' => $product->status == 'out' ? 'high' : 'medium',
                'created_at' => $product->updated_at ? $product->updated_at->toISOString() : now()->toISOString(),
                'read_at' => self::readMap()['low_stock_' . $product->id] ?? null,
            ];
        }

        // Sort by created_at descending (most recently updated low-stock products first)
        usort($notifications, function($a, $b) {
            return $b['created_at'] <=> $a['created_at'];
        });

        return $notifications;
    }

    public static function getUnreadCount($lastRead = null)
    {
        if ($lastRead === null && session()->has('notifications_last_read')) {
            $lastRead = session('notifications_last_read');
        }

        if (!$lastRead) {
            return count(array_filter(
                self::getNotifications(),
                fn ($n) => empty($n['read_at'])
            ));
        }

        try {
            $lastReadCarbon = $lastRead instanceof Carbon ? $lastRead : Carbon::parse($lastRead);

            $ids = Product::forUser()
                ->where(function ($q) {
                    $q->where('status', 'low')->orWhere('status', 'out');
                })
                ->where('updated_at', '>', $lastReadCarbon)
                ->pluck('id');

            $readMap = self::readMap();
            return $ids->filter(fn ($id) => !isset($readMap['low_stock_' . $id]))->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

    public static function getLatestNotificationTime()
    {
        $latest = Product::forUser()
            ->where(function ($q) {
                $q->where('status', 'low')->orWhere('status', 'out');
            })
            ->orderBy('updated_at', 'desc')
            ->value('updated_at');

        return $latest ? (is_string($latest) ? $latest : $latest->toISOString()) : null;
    }
}
