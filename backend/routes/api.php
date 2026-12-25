<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\POSController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\MemberController;

// Public routes
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');

// Protected routes
Route::middleware(['auth:sanctum', 'enforce.password_change'])->group(function () {
    // Auth
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    
    // Dashboard
    Route::get('dashboard', [DashboardController::class, 'index']);

    // POS (Point of Sale)
    Route::post('pos/checkout', [POSController::class, 'checkout']);
    Route::get('pos/sales', [POSController::class, 'sales']);
    Route::get('pos/sales/{sale}', [POSController::class, 'sale']);
    Route::post('pos/sales/{sale}/void', [POSController::class, 'void']);
    
    // Products
    Route::get('products', [ProductController::class, 'index']);
    Route::post('products', [ProductController::class, 'store']);
    // Specific product routes MUST come before the {product} wildcard
    Route::get('products/low-stock/alert', [ProductController::class, 'lowStock']);
    Route::get('products/expiring', [ProductController::class, 'expiring']);
    Route::get('products/restock-list', [ProductController::class, 'restockList']);
    Route::get('products/barcode/{code}', [ProductController::class, 'barcode']);
    Route::post('products/{product}/audit', [ProductController::class, 'audit']);
    Route::post('products/{product}/waste', [ProductController::class, 'waste']);
    Route::get('products/{product}', [ProductController::class, 'show']);
    Route::put('products/{product}', [ProductController::class, 'update']);
    Route::delete('products/{product}', [ProductController::class, 'destroy']);
    
    // Transactions
    Route::get('transactions', [TransactionController::class, 'index']);
    Route::post('transactions', [TransactionController::class, 'store']);
    Route::get('transactions/{transaction}', [TransactionController::class, 'show']);
    
    // Categories
    Route::get('categories', [CategoryController::class, 'index']);
    Route::post('categories', [CategoryController::class, 'store']);
    Route::get('categories/{category}', [CategoryController::class, 'show']);
    Route::put('categories/{category}', [CategoryController::class, 'update']);
    Route::delete('categories/{category}', [CategoryController::class, 'destroy']);
    
    // Reports
    Route::get('reports', [ReportController::class, 'index']);
    
    // User profile & password
    Route::put('user/profile', [UserController::class, 'updateProfile']);
    Route::put('user/password', [UserController::class, 'updatePassword'])->middleware('throttle:10,1');
    
    // Notifications
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/count', [NotificationController::class, 'count']);
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    
    // SLP Member lookup for POS & self-service
    Route::get('members', [MemberController::class, 'apiList']);
    Route::get('members/lookup', [MemberController::class, 'lookup']);
    Route::get('member/me', [MemberController::class, 'me']);

    // Purchases (Restocking / Kompra)
    Route::get('purchases', [\App\Http\Controllers\Api\PurchaseController::class, 'index']);
    Route::post('purchases', [\App\Http\Controllers\Api\PurchaseController::class, 'store']);
    
    // Push token management
    Route::post('user/push-token', [\App\Http\Controllers\Api\PushTokenController::class, 'store']);
});
