<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\PresensiController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RiwayatController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::post('/profile/foto', [ProfileController::class, 'updateFoto']);
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/riwayat', [RiwayatController::class, 'index']);
    Route::post('/presensi', [PresensiController::class, 'store'])->middleware('throttle:20,1');
});