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


// FSPBX_DEVICE_WALLPAPER_ROUTES
Route::middleware(['auth'])
    ->prefix('wallpaper-manager/devices')
    ->name('wallpaper-manager.devices.')
    ->group(function () {

        Route::get(
            '/{deviceUuid}',
            [
                \App\Http\Controllers\DeviceWallpaperController::class,
                'show'
            ]
        )->name('show');

        Route::post(
            '/{deviceUuid}',
            [
                \App\Http\Controllers\DeviceWallpaperController::class,
                'save'
            ]
        )->name('save');
    });
// FSPBX_DEVICE_WALLPAPER_ROUTES_END

require __DIR__ . '/firmware-manager.php';
