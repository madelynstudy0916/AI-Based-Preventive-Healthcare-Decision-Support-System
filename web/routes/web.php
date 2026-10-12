<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthRecordController;
use App\Http\Controllers\PredictionController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegistrationForm'])
        ->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->name('register.store');
    Route::get('/login', [AuthController::class, 'showLoginForm'])
        ->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');
    Route::get('/prediction', [PredictionController::class, 'create'])
        ->name('prediction.create');
    Route::post('/prediction', [PredictionController::class, 'store'])
        ->name('prediction.store');
    Route::get('/health-records', [HealthRecordController::class, 'index'])
        ->name('health-records.index');

    Route::get('/admin', function () {
        return view('admin.dashboard');
    })->middleware(EnsureUserIsAdmin::class)
        ->name('admin.dashboard');
});
