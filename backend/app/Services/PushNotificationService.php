<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Notifications\ExpiryAlertNotification;
use App\Notifications\StockAlertNotification;
use Illuminate\Support\Facades\Log;

class PushNotificationService
{
    /**
     * Capture the pre-update status, save, then push ONLY on transitions
     * into a low/out state (never on unchanged saves).
     */
    public static function checkAndNotifyStockTransition(Product $product, int $oldQuantity): void
    {
        // The product has already been saved by the caller
        $wasLow = self::isLowStock($oldQuantity, $product->max_stock, $product->min_stock);
        $isLow  = self::isLowStock($product->quantity, $product->max_stock, $product->min_stock);

        // Fire only on transition INTO low/out
        if (! $wasLow && $isLow) {
            $users = self::alertRecipients($product);

            foreach ($users as $user) {
                $user->notify(new StockAlertNotification(self::stockAlertBody($product)));
            }

            if ($users->isNotEmpty()) {
                Log::info('Push notification sent (stock)', [
                    'product_id' => $product->id,
                    'users_notified' => $users->count(),
                ]);
            }
        }
    }

    /**
     * Fire once when an item newly enters expired or expiring_soon range.
     * Called from the daily check. Dedup via last_notified_at so users
     * don't get spammed every day for the same product's same expiry status.
     */
    public static function checkAndNotifyExpiryTransition(Product $product): void
    {
        $status = $product->expiry_status; // computed accessor on model

        if (! in_array($status, ['expiring_soon', 'expired'])) {
            return;
        }

        // Deduplicate: if we already notified today, skip.
        // The cron runs daily, so this prevents repeat notifications
        // for the same product that remains in the same expiry state.
        if ($product->last_notified_at &&
            $product->last_notified_at->isToday()) {
            return;
        }

        $users = self::alertRecipients($product);

        foreach ($users as $user) {
            $user->notify(new ExpiryAlertNotification(self::expiryAlertBody($product)));
        }

        $product->update(['last_notified_at' => now()]);

        if ($users->isNotEmpty()) {
            Log::info('Push notification sent (expiry)', [
                'product_id' => $product->id,
                'status'     => $status,
                'users_notified' => $users->count(),
            ]);
        }
    }

    /**
     * Who receives push alerts for a product: every Admin (system-wide
     * supervisors), plus the staff of the product's OWN store — the
     * owning Manager and the Cashier/Staff created under them.
     *
     * Both alert paths used to notify every Admin/Manager/Cashier/Staff
     * with an active token, so each store's devices learned the other
     * stores' product names and stock levels. An unassigned product
     * (user_id null) alerts Admins only.
     */
    protected static function alertRecipients(Product $product)
    {
        $ownerId = $product->user_id;

        return User::whereIn('role', ['Admin', 'Manager', 'Cashier', 'Staff'])
            ->whereHas('pushTokens', function ($q) {
                $q->where('is_active', true);
            })
            ->where(function ($q) use ($ownerId) {
                $q->where('role', 'Admin');
                if ($ownerId !== null) {
                    $q->orWhere('id', $ownerId)
                      ->orWhere('created_by', $ownerId);
                }
            })
            ->get();
    }

    protected static function isLowStock(int $qty, ?int $maxStock, ?int $minStock): bool
    {
        if ($qty <= 0) return true;
        if ($minStock && $qty <= $minStock) return true;
        if ($maxStock && $qty <= $maxStock * 0.2) return true;
        return false;
    }

    protected static function stockAlertBody(Product $product): string
    {
        return "{$product->name} is low ({$product->quantity} {$product->unit} remaining)";
    }

    protected static function expiryAlertBody(Product $product): string
    {
        $days = $product->days_to_expiry ?? 0;

        if ($product->expiry_status === 'expired') {
            return "{$product->name} expired " . abs($days) . " day(s) ago";
        }

        return "{$product->name} expires in {$days} day(s)";
    }
}
