<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CashbackController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::post('/play', [CashbackController::class, 'play']);
    Route::get('/status', [CashbackController::class, 'status']);
});
