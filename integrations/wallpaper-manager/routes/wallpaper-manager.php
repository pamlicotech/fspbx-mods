<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WallpaperManagerController;

Route::middleware(['auth'])
    ->prefix('wallpaper-manager')
    ->name('wallpaper-manager.')
    ->group(function () {

        Route::get(
            '/',
            [WallpaperManagerController::class, 'index']
        )->name('index');

        Route::post(
            '/action',
            [WallpaperManagerController::class, 'action']
        )->name('action');

    });
