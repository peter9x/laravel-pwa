<?php

namespace Peter9x\LaravelPwa\Http\Controllers;

use Illuminate\Http\Request;
use Peter9x\LaravelPwa\Pwa;
use Peter9x\LaravelPwa\PwaApp;

trait ResolvesApp
{
    /**
     * The PWA the matched route belongs to (see routes/pwa.php).
     */
    protected function pwaApp(Request $request, Pwa $pwa): PwaApp
    {
        $name = $request->route()?->defaults['pwaApp'] ?? null;

        return $pwa->app(is_string($name) ? $name : null);
    }
}
