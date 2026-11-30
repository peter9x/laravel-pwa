<?php

use Peter9x\LaravelPwa\Facades\Pwa;

function workerConfig(): array
{
    return Pwa::app()->serviceWorker()->config();
}

it('defaults to network first with the offline page', function () {
    expect(workerConfig())
        ->offlineUrl->toBe('/offline')
        ->skipWaiting->toBe('prompt')
        ->protocol->toBe(2)
        ->and(workerConfig()['navigation'])->toBe([
            'strategy' => 'network-first',
            'fallback' => 'offline-page',
            'appShell' => null,
            'allow' => ['/*'],
            'maxEntries' => 50,
        ]);
});

it('describes each navigation strategy', function (string $strategy, string $fallback, ?string $offlineUrl, ?string $appShell) {
    config()->set('pwa.service_worker.navigation.strategy', $strategy);
    config()->set('pwa.service_worker.navigation.fallback', $fallback);

    expect(workerConfig())
        ->offlineUrl->toBe($offlineUrl)
        ->and(workerConfig()['navigation'])->toMatchArray(['strategy' => $strategy, 'fallback' => $fallback, 'appShell' => $appShell]);
})->with([
    ['network-first', 'offline-page', '/offline', null],
    ['network-first', 'app-shell', null, '/'],
    ['network-first', 'none', null, null],
    ['app-shell', 'app-shell', null, '/'],
    ['app-shell', 'offline-page', '/offline', '/'],
    ['cache-first', 'offline-page', '/offline', null],
    ['cache-first', 'none', null, null],
]);

it('uses the configured app shell and allow list', function () {
    config()->set('pwa.service_worker.navigation', [
        'strategy' => 'app-shell',
        'fallback' => 'app-shell',
        'app_shell' => '/app',
        'allow' => ['/app', '/app/*'],
    ]);

    expect(workerConfig()['navigation'])->toMatchArray(['appShell' => '/app', 'allow' => ['/app', '/app/*']]);
});

it('falls back to safe values for unknown strategies', function () {
    config()->set('pwa.service_worker.navigation.strategy', 'app-shel');
    config()->set('pwa.service_worker.navigation.fallback', 'offline');
    config()->set('pwa.service_worker.skip_waiting', 'always');

    expect(workerConfig()['navigation'])->toMatchArray(['strategy' => 'network-first', 'fallback' => 'offline-page'])
        ->and(workerConfig()['skipWaiting'])->toBe('prompt');
});

it('activates new versions right away with skip_waiting auto', function () {
    config()->set('pwa.service_worker.skip_waiting', 'auto');

    expect(workerConfig()['skipWaiting'])->toBe('auto');
});

it('turns exclude and runtime into ordered rules', function () {
    config()->set('pwa.service_worker.exclude', ['/api/*', '/up']);
    config()->set('pwa.service_worker.runtime', [
        ['match' => '/build/*', 'strategy' => 'cache-first'],
        ['match' => ['image', 'font', '/media/*'], 'strategy' => 'stale-while-revalidate', 'max_entries' => 80],
        ['match' => '/reports/*', 'strategy' => 'network-first', 'cache' => 'Reports'],
        ['match' => '/webhooks/*', 'strategy' => 'network-only'],
        ['match' => '/typo/*', 'strategy' => 'cache-frist'],
        ['strategy' => 'cache-first'],
    ]);

    expect(workerConfig()['rules'])->toBe([
        ['paths' => ['/api/*', '/up'], 'destinations' => [], 'strategy' => 'network-only', 'cache' => 'api-up', 'maxEntries' => null],
        ['paths' => ['/build/*'], 'destinations' => [], 'strategy' => 'cache-first', 'cache' => 'build', 'maxEntries' => null],
        ['paths' => ['/media/*'], 'destinations' => ['image', 'font'], 'strategy' => 'stale-while-revalidate', 'cache' => 'image-font-media', 'maxEntries' => 80],
        ['paths' => ['/reports/*'], 'destinations' => [], 'strategy' => 'network-first', 'cache' => 'reports', 'maxEntries' => null],
        ['paths' => ['/webhooks/*'], 'destinations' => [], 'strategy' => 'network-only', 'cache' => 'webhooks', 'maxEntries' => null],
    ])->and(workerConfig()['exclude'])->toBe(['/api/*', '/up', '/webhooks/*']);
});

it('always caches the vite build, wherever it is', function () {
    config()->set('pwa.service_worker.precache.build_directory', 'dist');
    config()->set('pwa.service_worker.runtime', []);

    expect(workerConfig()['rules'])->toContain(
        ['paths' => ['/dist/*'], 'destinations' => [], 'strategy' => 'cache-first', 'cache' => 'dist', 'maxEntries' => null],
    );

    config()->set('pwa.service_worker.precache.vite', false);

    expect(collect(workerConfig()['rules'])->pluck('cache'))->not->toContain('dist');
});

it('changes version when the navigation changes', function () {
    $before = Pwa::version();

    config()->set('pwa.service_worker.navigation.strategy', 'app-shell');

    expect(Pwa::version())->not->toBe($before);
});

it('serves the pwa under a prefix without apps', function () {
    config()->set('pwa.prefix', 'app');

    expect(Pwa::app())
        ->manifestUrl()->toBe('/app/manifest.webmanifest')
        ->serviceWorkerUrl()->toBe('/app/sw.js')
        ->offlineUrl()->toBe('/app/offline')
        ->scope()->toBe('/app')
        ->startUrl()->toBe('/app')
        ->and(Pwa::manifest())->toMatchArray(['id' => '/app', 'start_url' => '/app', 'scope' => '/app']);
});

it('keeps explicit scopes under a prefix', function () {
    config()->set('pwa.prefix', '/app');
    config()->set('pwa.manifest.start_url', '/app/home');
    config()->set('pwa.service_worker.scope', '/app/');

    expect(Pwa::app())->startUrl()->toBe('/app/home')->scope()->toBe('/app/')->manifestId()->toBe('/app/home');
});
