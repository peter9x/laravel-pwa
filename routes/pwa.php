<?php

use Illuminate\Support\Facades\Route;
use Peter9x\LaravelPwa\Http\Controllers\ManifestController;
use Peter9x\LaravelPwa\Http\Controllers\OfflineController;
use Peter9x\LaravelPwa\Http\Controllers\ServiceWorkerController;

Route::middleware(config('pwa.routes.middleware', []))->group(function () {
    Route::get(config('pwa.routes.manifest', '/manifest.webmanifest'), ManifestController::class)->name('pwa.manifest');
    Route::get(config('pwa.service_worker.path', '/sw.js'), ServiceWorkerController::class)->name('pwa.sw');
    Route::get(config('pwa.routes.offline', '/offline'), OfflineController::class)->name('pwa.offline');
});
