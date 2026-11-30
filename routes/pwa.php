<?php

use Illuminate\Support\Facades\Route;
use Peter9x\LaravelPwa\Http\Controllers\ManifestController;
use Peter9x\LaravelPwa\Http\Controllers\OfflineController;
use Peter9x\LaravelPwa\Http\Controllers\ServiceWorkerController;
use Peter9x\LaravelPwa\Pwa;
use Peter9x\LaravelPwa\PwaApp;

$apps = array_filter(app(Pwa::class)->apps(), fn (PwaApp $app) => $app->routesEnabled());

// Apps bound to a domain go first: an app without one answers on every host
// and would otherwise shadow them when they share a path.
uasort($apps, fn (PwaApp $a, PwaApp $b) => ($a->domain() === null) <=> ($b->domain() === null));

foreach ($apps as $app) {
    $routes = Route::middleware((array) $app->get('routes.middleware', []));

    if ($app->domain() !== null) {
        $routes->domain($app->domain());
    }

    $routes->group(function () use ($app) {
        Route::get($app->manifestUrl(), ManifestController::class)
            ->name($app->routeName('manifest'))
            ->defaults('pwaApp', $app->name());

        Route::get($app->serviceWorkerUrl(), ServiceWorkerController::class)
            ->name($app->routeName('sw'))
            ->defaults('pwaApp', $app->name());

        if ($app->usesOfflinePage()) {
            Route::get($app->offlineUrl(), OfflineController::class)
                ->name($app->routeName('offline'))
                ->defaults('pwaApp', $app->name());
        }
    });
}
