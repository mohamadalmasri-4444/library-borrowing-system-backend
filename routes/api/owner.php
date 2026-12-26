<?php

use App\Http\Controllers\Api\BorrowingRequestController;
use App\Http\Controllers\Api\Catalog\BookController;
use App\Http\Controllers\Api\Catalog\CategoryController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ReportController;
use Illuminate\Support\Facades\Route;

// Owner-only routes (already behind auth:sanctum + role:owner).

// Catalog management
Route::post('/categories', [CategoryController::class, 'store']);
Route::post('/books', [BookController::class, 'store']);

// Borrowing requests workflow
Route::put('/borrowing-requests/{id}/approve', [BorrowingRequestController::class, 'approve'])->whereNumber('id');
Route::put('/borrowing-requests/{id}/ship', [BorrowingRequestController::class, 'ship'])->whereNumber('id');

// Payments & Wallets management
Route::post('/wallets/top-up', [PaymentController::class, 'topUp']);
Route::put('/payments/{id}/confirm', [PaymentController::class, 'confirm'])->whereNumber('id');
Route::put('/payments/{id}/status', [PaymentController::class, 'updateStatus'])->whereNumber('id');

// Owner reports
Route::get('/reports/owner', [ReportController::class, 'ownerReport']);
