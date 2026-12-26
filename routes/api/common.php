<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BorrowingRequestController;
use App\Http\Controllers\Api\Catalog\BookController;
use App\Http\Controllers\Api\Catalog\CategoryController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

// Routes of BOTH roles (already behind auth:sanctum).

Route::post('/logout', [AuthController::class, 'logout']);

Route::get('/profile', [ProfileController::class, 'show']);
Route::put('/profile', [ProfileController::class, 'update']);
Route::put('/profile/password', [ProfileController::class, 'updatePassword']);

// Wallet balance for current user
Route::get('/wallet', [PaymentController::class, 'myWallet']);

// Catalog (read-only; creating / editing books and categories is in owner.php).
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/books', [BookController::class, 'index']);
Route::get('/books/{book}', [BookController::class, 'show'])->whereNumber('book');

// Borrowing requests: a borrower sees his own, the owner sees all.
Route::get('/borrowing-requests', [BorrowingRequestController::class, 'index']);
Route::get('/borrowing-requests/{id}', [BorrowingRequestController::class, 'show'])->whereNumber('id');
Route::put('/borrowing-requests/{id}/receive', [BorrowingRequestController::class, 'receive'])->whereNumber('id');
