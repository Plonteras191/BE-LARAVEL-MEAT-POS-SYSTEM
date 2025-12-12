<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ManageController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AuthController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Public Authentication Routes
Route::post('/login', [AuthController::class, 'login']);

// Protected Routes
Route::middleware('auth.token')->group(function () {
    // Auth Routes
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Dashboard Routes
    Route::get('/dashboard', [DashboardController::class, 'getDashboardData']);
    Route::get('/dashboard/quick-stats', [DashboardController::class, 'getQuickStats']);

    // Product Routes
    Route::prefix('products')->group(function () {
        Route::get('/', [ManageController::class, 'getProducts']);
        Route::get('/with-deleted', [ManageController::class, 'getProductsWithDeleted']);
        Route::post('/', [ManageController::class, 'createProduct']);
        Route::put('/', [ManageController::class, 'updateProduct']);
        Route::delete('/{id}', [ManageController::class, 'deleteProduct']);
        Route::post('/{id}/restore', [ManageController::class, 'restoreProduct']);
        Route::post('/update-statuses', [ManageController::class, 'updateProductStatuses']);
    });

    // Category Routes
    Route::get('/categories', [ManageController::class, 'getCategories']);

    // Stock Adjustment Routes
    Route::post('/stock-adjustments', [ManageController::class, 'createStockAdjustment']);

    // Point of Sale Routes
    Route::prefix('sales')->group(function () {
        Route::post('/', [POSController::class, 'createSale']);
        Route::get('/', [POSController::class, 'getAllSales']);
        Route::get('/summary', [POSController::class, 'getSalesSummary']);
        Route::get('/{id}', [POSController::class, 'getSale']);
    });

    // Reports Routes
    Route::prefix('reports')->group(function () {
        Route::get('/{type}', [ReportsController::class, 'getReport']);
    });
});
