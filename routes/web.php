<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
    Route::put('goodreads-connection', [DashboardController::class, 'connectGoodreads'])->middleware('throttle:10,1')->name('goodreads-connection.update');
    Route::delete('goodreads-connection', [DashboardController::class, 'disconnectGoodreads'])->name('goodreads-connection.destroy');
    Route::post('api-tokens', [DashboardController::class, 'createToken'])->name('api-tokens.store');
    Route::delete('api-tokens/{token}', [DashboardController::class, 'revokeToken'])->whereNumber('token')->name('api-tokens.destroy');
});

require __DIR__.'/settings.php';
