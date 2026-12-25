<?php

// Simple test to verify backend connectivity
require __DIR__.'/vendor/autoload.php';

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Test route to verify Laravel is working
Route::get('/test-backend', function() {
    return response()->json([
        'status' => 'success',
        'message' => 'Backend is working',
        'timestamp' => now()->toDateTimeString(),
        'laravel_version' => app()->version(),
        'environment' => app()->environment(),
        'routes' => [
            'dashboard' => route('dashboard'),
            'products' => route('products.index'),
            'transactions' => route('transactions.index'),
            'settings' => route('settings.index'),
            'reports' => route('reports.index'),
        ]
    ]);
});

// Test Inertia response
Route::get('/test-inertia', function() {
    return inertia('Dashboard', [
        'test' => true,
        'message' => 'Inertia is working',
        'timestamp' => now()->toDateTimeString()
    ]);
});
