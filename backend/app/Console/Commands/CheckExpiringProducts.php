<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\PushNotificationService;
use Illuminate\Console\Command;

class CheckExpiringProducts extends Command
{
    protected $signature = 'products:check-expiry';
    protected $description = 'Check all products for new expiry warnings and push notifications';

    public function handle()
    {
        $processed = 0;

        Product::whereNotNull('expiry_date')
            ->whereDate('expiry_date', '>=', now()->subDays(30)) // skip ancient expired
            ->chunk(100, function ($products) use (&$processed) {
                foreach ($products as $product) {
                    PushNotificationService::checkAndNotifyExpiryTransition($product);
                    $processed++;
                }
            });

        $this->info("Checked {$processed} products with expiry dates.");
        return 0;
    }
}
