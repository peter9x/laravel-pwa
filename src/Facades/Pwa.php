<?php

namespace Peter9x\LaravelPwa\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool enabled()
 * @method static array<string, mixed> manifest()
 * @method static string version()
 * @method static \Illuminate\Support\HtmlString head()
 * @method static string manifestUrl()
 * @method static string serviceWorkerUrl()
 * @method static string scope()
 * @method static \Peter9x\LaravelPwa\Support\Assets assets()
 *
 * @see \Peter9x\LaravelPwa\Pwa
 */
class Pwa extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Peter9x\LaravelPwa\Pwa::class;
    }
}
