<?php

use App\Http\Controllers\Api\Borrower\FavoriteController;
use App\Http\Controllers\Api\BorrowingRequestController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ReportController;
use Illuminate\Support\Facades\Route;

// Borrower-only routes (already behind auth:sanctum + role:borrower).

Route::get('/favorites', [FavoriteController::class, 'index']);
Route::post('/favorites', [FavoriteController::class, 'store']);
Route::delete('/favorites/{book}', [FavoriteController::class, 'destroy'])->whereNumber('book');

Route::post('/borrowing-requests', [BorrowingRequestController::class, 'store']);

// Wallet payment & Borrower reports
Route::post('/payments/{id}/pay-wallet', [PaymentController::class, 'payWithWallet'])->whereNumber('id');
Route::get('/reports/borrower', [ReportController::class, 'borrowerReport']);
