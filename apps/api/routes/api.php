<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\ServiceController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Entity CRUD — ADR-B2: apiResource registers 5 routes per entity
    // (index, store, show, update, destroy). create/edit HTML routes are excluded.
    Route::apiResource('clients', ClientController::class);
    Route::apiResource('products', ProductController::class);
    Route::apiResource('services', ServiceController::class);

    // ADR-9: sales are append-only — only index, store, show. No update/delete.
    Route::apiResource('sales', SaleController::class)->only(['index', 'store', 'show']);

    // Dashboard — single read-only aggregate endpoint (ADR-1: one endpoint, flat envelope).
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
});

Route::get('/health', fn () => response()->json(['status' => 'ok']));
