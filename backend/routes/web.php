<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\PasswordRecoveryController;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

// Redirect root to login
Route::get('/', function () {
    return redirect()->route('login');
});

// Authentication
Route::get('login', [LoginController::class, 'showLogin'])->name('login');
Route::post('login', [LoginController::class, 'login']);
Route::get('forgot-password', function () {
    return inertia('ForgotPassword');
})->name('forgot-password');


/*
|--------------------------------------------------------------------------
| Protected Routes (Requires Login)
|--------------------------------------------------------------------------
*/

Route::middleware(['check.login'])->group(function () {

    // Logout
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');

    // Dashboard
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Web POS retired (PR F): the register page was unreachable in
    // practice — web login admits only Admin/Manager while the POS guard
    // admitted only Cashier/Staff — and its internals were broken
    // (shadowed member lookup, unshareable receipt flash, a shift drawer
    // that never loaded). Selling happens in the mobile app (Api POS);
    // the web keeps sales history/reports. The old pos/{sale}/void route
    // also goes away: it was a live endpoint with no UI calling it.

    // POS Sales History (Admin & Manager)
    Route::get('sales/export', [SaleController::class, 'export'])->name('sales.export');
    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');

    // Products
    Route::get('products/export', [ProductController::class, 'export'])->name('products.export');
    Route::get('products/restock-export', [ProductController::class, 'restockExport'])->name('products.restock.export');
    Route::post('products/{product}/waste', [ProductController::class, 'logWaste'])->name('products.waste');
    Route::resource('products', ProductController::class);

    // Transactions
    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('transactions/create', [TransactionController::class, 'create'])->name('transactions.create');
    Route::post('transactions', [TransactionController::class, 'store'])->name('transactions.store');
    // export must be defined before {transaction}: after it, the wildcard
    // swallowed "export" as a transaction id and the export 404'd.
    Route::get('transactions/export', [TransactionController::class, 'export'])->name('transactions.export');
    Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
    Route::delete('transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');

    // Reports
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');

    // Settings
    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('settings', [SettingsController::class, 'update'])->name('settings.update.post');
    Route::post('settings/avatar', [SettingsController::class, 'uploadAvatar'])->name('settings.avatar.upload');
    Route::delete('settings/avatar', [SettingsController::class, 'removeAvatar'])->name('settings.avatar.remove');
    Route::post('settings/test-notification', [SettingsController::class, 'sendTestNotification'])->name('settings.test.notification');
    Route::get('settings/export', [SettingsController::class, 'export'])->name('settings.export');
    Route::get('settings/reset', [SettingsController::class, 'reset'])->name('settings.reset');

    // SLP Members (Admin + Manager)
    // lookup must be defined before the resource: after it, the {member}
    // wildcard swallowed "lookup" as a member id and the lookup 404'd.
    Route::get('members/lookup', [MemberController::class, 'lookup'])->name('members.lookup');
    Route::resource('members', MemberController::class);
    Route::post('members/{member}/redeem', [MemberController::class, 'redeem'])->name('members.redeem');

    // Admin-only: full DB dump + cache clearing + full system reset
    Route::middleware(['check.admin'])->group(function () {
        Route::get('settings/export-data', [SettingsController::class, 'exportData'])->name('settings.export.data');
        Route::get('settings/clear-cache', [SettingsController::class, 'clearCache'])->name('settings.clear.cache');
        Route::post('settings/full-reset', [SettingsController::class, 'fullReset'])->name('settings.full.reset');
    });

    // Notifications
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');


    /*
    |--------------------------------------------------------------------------
    | Admin-Only Routes
    |--------------------------------------------------------------------------
    */

    // Forced password change for web users
    Route::get('change-password', [PasswordRecoveryController::class, 'showChangePassword'])->name('password.change');
    Route::put('change-password', [PasswordRecoveryController::class, 'updatePassword'])->name('password.update')->middleware('throttle:10,1');

    // Admin-assisted password recovery
    Route::get('users/{user}/reset-password', [PasswordRecoveryController::class, 'confirmReset'])->name('users.reset-password');
    Route::post('users/{user}/reset-password', [PasswordRecoveryController::class, 'reset'])->name('users.reset-password.post')->middleware('throttle:10,1');

    Route::middleware(['check.admin'])->group(function () {
        Route::resource('users', UserController::class)->except(['create', 'store']);
    });
});
