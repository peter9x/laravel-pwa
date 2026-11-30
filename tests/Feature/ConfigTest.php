<?php

use Peter9x\LaravelPwa\Facades\Pwa;
use Peter9x\LaravelPwa\PwaServiceProvider;
use Peter9x\LaravelPwa\Support\Config;

it('merges maps deeply and replaces lists', function () {
    $merged = Config::merge(
        ['a' => ['x' => 1, 'y' => ['p' => 1, 'q' => 2]], 'list' => [1, 2, 3], 'keep' => true],
        ['a' => ['y' => ['q' => 9], 'z' => 3], 'list' => [4], 'empty' => []],
    );

    expect($merged)->toBe([
        'a' => ['x' => 1, 'y' => ['p' => 1, 'q' => 9], 'z' => 3],
        'list' => [4],
        'keep' => true,
        'empty' => [],
    ]);
});

it('lets an empty list replace the default one', function () {
    expect(Config::merge(['exclude' => ['/api/*']], ['exclude' => []]))->toBe(['exclude' => []]);
});

it('gives new nested options a default under a config published by 0.1', function () {
    // A 0.1 config file, as loaded by Laravel before the provider registers.
    config()->set('pwa', [
        'enabled' => true,
        'manifest' => ['name' => 'Legacy', 'start_url' => '/', 'scope' => '/', 'id' => '/'],
        'service_worker' => [
            'path' => '/worker.js',
            'scope' => '/',
            'cache_prefix' => 'pwa',
            'precache' => ['vite' => false],
            'exclude' => ['/api/*'],
            'runtime_max_entries' => 80,
        ],
        'routes' => ['enabled' => true, 'manifest' => '/app.webmanifest', 'offline' => '/offline', 'middleware' => []],
    ]);

    (new PwaServiceProvider(app()))->register();

    expect(config('pwa.service_worker'))
        ->path->toBe('/worker.js')
        ->skip_waiting->toBe('prompt')
        ->exclude->toBe(['/api/*'])
        ->and(config('pwa.service_worker.navigation'))->toMatchArray(['strategy' => 'network-first', 'fallback' => 'offline-page', 'allow' => ['/*']])
        ->and(config('pwa.service_worker.precache'))->toMatchArray(['vite' => false, 'build_directory' => 'build'])
        ->and(config('pwa.service_worker.runtime'))->toHaveCount(2)
        ->and(config('pwa.install_prompt.remind_after_days'))->toBe(14)
        ->and(config('pwa.apps'))->toBe([]);
});

it('treats a configuration without apps as a single default app', function () {
    expect(Pwa::usesApps())->toBeFalse()
        ->and(array_keys(Pwa::apps()))->toBe(['default'])
        ->and(Pwa::defaultApp())->toBe('default')
        ->and(Pwa::app()->named())->toBeFalse()
        ->and(Pwa::app()->cachePrefix())->toBe('pwa')
        ->and(Pwa::app()->routeName('sw'))->toBe('pwa.sw')
        ->and(app('router')->has(['pwa.manifest', 'pwa.sw', 'pwa.offline']))->toBeTrue();
});

it('finds the options a published config is missing', function () {
    $missing = Config::missingKeys(['enabled' => true, 'manifest' => [], 'service_worker' => ['path' => '/sw.js', 'precache' => ['vite' => true]]]);

    expect($missing)
        ->toContain('debug', 'apps', 'service_worker.navigation', 'service_worker.precache.urls')
        ->not->toContain('enabled', 'service_worker.path', 'manifest.name');
});

it('finds unknown options, also inside apps', function () {
    $unknown = Config::unknownKeys([
        'enabeld' => true,
        'manifest' => ['prefer_related_applications' => false],
        'service_worker' => ['navigation' => ['strategy' => 'app-shell', 'fallbak' => 'none'], 'runtime_max_entries' => 10],
        'apps' => ['kiosk' => ['domain' => 'kiosk.test', 'service_worker' => ['skipWaiting' => 'auto']]],
    ]);

    expect($unknown)->toBe(['enabeld', 'service_worker.navigation.fallbak', 'apps.kiosk.service_worker.skipWaiting']);
});

it('ships a config file without unknown or missing options', function () {
    expect(Config::unknownKeys(Config::defaults()))->toBe([])
        ->and(Config::missingKeys(Config::defaults()))->toBe([]);
});

it('keeps the php and the typescript protocol in sync', function () {
    preg_match('/PROTOCOL = (\d+);/', file_get_contents(__DIR__.'/../../resources/js/protocol.ts'), $matches);

    expect((int) $matches[1])->toBe(Peter9x\LaravelPwa\Pwa::PROTOCOL);
});
