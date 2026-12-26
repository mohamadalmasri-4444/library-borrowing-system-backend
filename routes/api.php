<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes - SKELETON (change it only through a reviewed pull request)
|--------------------------------------------------------------------------
| Each developer owns the files below and never needs to edit this one:
|
|   routes/api/common.php         both roles          (developer 1)
|   routes/api/borrower.php       borrower only       (developer 1)
|   routes/api/owner.php          owner only          (developer 2)
|   routes/api/notifications.php  both roles          (developer 2)
*/

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::group([], __DIR__.'/api/common.php');
    Route::group([], __DIR__.'/api/notifications.php');

    Route::middleware('role:borrower')->group(__DIR__.'/api/borrower.php');
    Route::middleware('role:owner')->group(__DIR__.'/api/owner.php');
});
