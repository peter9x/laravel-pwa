<?php

namespace Peter9x\LaravelPwa\Http\Controllers;

use Illuminate\Contracts\View\View;
use Peter9x\LaravelPwa\Pwa;

class OfflineController
{
    public function __invoke(Pwa $pwa): View
    {
        $manifest = $pwa->manifest();
        $assets = $pwa->assets();

        return view('pwa::offline', [
            'appName' => $manifest['name'] ?? config('app.name'),
            'title' => config('pwa.offline.title', 'You are offline'),
            'message' => config('pwa.offline.message', 'Check your internet connection and try again.'),
            'retry' => config('pwa.offline.retry', 'Try again'),
            'themeColor' => $manifest['theme_color'] ?? '#4f46e5',
            'backgroundColor' => $manifest['background_color'] ?? '#ffffff',
            'backgroundImage' => $assets->backgroundImageUrl(),
            'icon' => $assets->exists('icon-192.png') ? $assets->url('icon-192.png') : null,
        ]);
    }
}
