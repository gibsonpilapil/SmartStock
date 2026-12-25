<?php

use App\Console\Commands\CheckExpiringProducts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Run the expiry check daily at 9 AM
Schedule::command(CheckExpiringProducts::class)->dailyAt('09:00');
