<?php

use App\Http\Controllers\FirmwareManagerController;
use Illuminate\Support\Facades\Route;

Route::get('/phone-firmware/{sha256}/{filename}', [FirmwareManagerController::class, 'download'])
    ->where(['sha256' => '[a-f0-9]{64}', 'filename' => '[a-zA-Z0-9][a-zA-Z0-9._-]{0,149}'])
    ->name('firmware-manager.download');

Route::middleware('auth')->prefix('firmware-manager')->name('firmware-manager.')->group(function () {
    Route::get('/', [FirmwareManagerController::class, 'index'])->name('index');
    Route::post('/upload', [FirmwareManagerController::class, 'upload'])->name('upload');
    Route::post('/bulk', [FirmwareManagerController::class, 'bulk'])->name('bulk');
    Route::post('/assign', [FirmwareManagerController::class, 'assign'])->name('assign');
});
