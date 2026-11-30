<?php

namespace Peter9x\LaravelPwa\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Peter9x\LaravelPwa\Pwa;

class OfflineController
{
    use ResolvesApp;

    public function __invoke(Request $request, Pwa $pwa): View
    {
        $app = $this->pwaApp($request, $pwa);
        $manifest = $app->manifest()->build();
        $assets = $app->assets();

        return view('pwa::offline', [
            'appName' => $manifest['name'] ?? config('app.name'),
            'title' => $app->get('offline.title', 'You are offline'),
            'message' => $app->get('offline.message', 'Check your internet connection and try again.'),
            'retry' => $app->get('offline.retry', 'Try again'),
            'themeColor' => $manifest['theme_color'] ?? '#4f46e5',
            'backgroundColor' => $manifest['background_color'] ?? '#ffffff',
            'backgroundImage' => $assets->backgroundImageUrl(),
            'icon' => $assets->exists('icon-192.png') ? $assets->url('icon-192.png') : null,
        ]);
    }
}
