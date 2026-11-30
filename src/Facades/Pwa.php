<?php

namespace Peter9x\LaravelPwa\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool enabled()
 * @method static bool usesApps()
 * @method static array<string, \Peter9x\LaravelPwa\PwaApp> apps()
 * @method static \Peter9x\LaravelPwa\PwaApp app(?string $name = null)
 * @method static string defaultApp()
 * @method static array<string, mixed> manifest(?string $app = null)
 * @method static string version(?string $app = null)
 * @method static \Illuminate\Support\HtmlString head(?string $app = null)
 * @method static string manifestUrl(?string $app = null)
 * @method static string serviceWorkerUrl(?string $app = null)
 * @method static string scope(?string $app = null)
 * @method static \Peter9x\LaravelPwa\Support\Assets assets(?string $app = null)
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
