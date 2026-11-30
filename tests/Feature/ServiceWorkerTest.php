<?php

use Peter9x\LaravelPwa\Facades\Pwa;
use Peter9x\LaravelPwa\ServiceWorker\ServiceWorkerBuilder;

function injectedConfig(string $script): array
{
    preg_match('/^self\.__PWA_CONFIG__ = (.+);$/m', $script, $matches);

    return json_decode($matches[1], true);
}

it('serves the service worker with safe headers', function () {
    $response = $this->get('/sw.js')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('application/javascript')
        ->and($response->headers->get('Cache-Control'))->toContain('no-cache')
        ->and($response->headers->get('Service-Worker-Allowed'))->toBe('/')
        ->and($response->getContent())->toContain("addEventListener('fetch'");
});

it('does not start a session or set cookies', function () {
    expect($this->get('/sw.js')->headers->getCookies())->toBeEmpty()
        ->and($this->get('/offline')->headers->getCookies())->toBeEmpty();
});

it('injects the configuration', function () {
    $this->installDefaultIcons();
    config()->set('pwa.service_worker.precache.urls', ['/fonts/inter.woff2']);

    $config = injectedConfig($this->get('/sw.js')->getContent());

    expect($config)
        ->offlineUrl->toBe('/offline')
        ->buildPath->toBe('/build/')
        ->cachePrefix->toBe('pwa')
        ->version->toBe(Pwa::version())
        ->and($config['precache'])->toContain('/fonts/inter.woff2')
        ->and($config['exclude'])->toContain('/api/*');
});

it('precaches every file of the vite build', function () {
    $this->writeViteManifest([
        'resources/js/app.tsx' => [
            'file' => 'assets/app-abc123.js',
            'css' => ['assets/app-def456.css'],
            'assets' => ['assets/logo-789.svg'],
            'isEntry' => true,
        ],
        'resources/js/pages/dashboard.tsx' => ['file' => 'assets/dashboard-111.js'],
    ]);

    expect(injectedConfig($this->get('/sw.js')->getContent())['precache'])->toBe([
        '/build/assets/app-abc123.js',
        '/build/assets/app-def456.css',
        '/build/assets/logo-789.svg',
        '/build/assets/dashboard-111.js',
    ]);
});

it('only precaches what the configured entries reach', function () {
    config()->set('pwa.service_worker.precache.vite_entries', ['resources/js/admin/app.tsx']);

    $this->writeViteManifest([
        'resources/js/admin/app.tsx' => [
            'file' => 'assets/admin-1.js',
            'css' => ['assets/admin-1.css'],
            'imports' => ['_vendor-1.js'],
            'dynamicImports' => ['resources/js/admin/pages/users.tsx'],
            'isEntry' => true,
        ],
        'resources/js/admin/pages/users.tsx' => ['file' => 'assets/users-1.js', 'imports' => ['_vendor-1.js']],
        '_vendor-1.js' => ['file' => 'assets/vendor-1.js'],
        'resources/js/site/app.tsx' => [
            'file' => 'assets/site-1.js',
            'css' => ['assets/site-1.css'],
            'imports' => ['_vendor-1.js'],
            'isEntry' => true,
        ],
    ]);

    expect(injectedConfig($this->get('/sw.js')->getContent())['precache'])->toBe([
        '/build/assets/admin-1.js',
        '/build/assets/admin-1.css',
        '/build/assets/vendor-1.js',
        '/build/assets/users-1.js',
    ]);
});

it('matches entries with wildcards', function () {
    config()->set('pwa.service_worker.precache.vite_entries', ['resources/js/admin/*']);

    $this->writeViteManifest([
        'resources/js/admin/app.tsx' => ['file' => 'assets/admin-1.js'],
        'resources/js/site/app.tsx' => ['file' => 'assets/site-1.js'],
    ]);

    expect(injectedConfig($this->get('/sw.js')->getContent())['precache'])->toBe(['/build/assets/admin-1.js']);
});

it('sends requests from excluded pages straight to the network', function () {
    expect($this->get('/sw.js')->getContent())->toContain('unlessFromExcludedPage');
});

it('does not precache the build while the vite dev server runs', function () {
    $this->writeViteManifest(['resources/js/app.tsx' => ['file' => 'assets/app-abc123.js']]);
    touch(public_path('hot'));

    expect(injectedConfig($this->get('/sw.js')->getContent())['precache'])->toBe([]);
});

it('changes version when the build changes', function () {
    $this->writeViteManifest(['resources/js/app.tsx' => ['file' => 'assets/app-1.js']]);
    $first = app(ServiceWorkerBuilder::class)->version();

    $this->writeViteManifest(['resources/js/app.tsx' => ['file' => 'assets/app-2.js']]);
    $second = app(ServiceWorkerBuilder::class)->version();

    expect($first)->not->toBe($second)
        ->and(app(ServiceWorkerBuilder::class)->version())->toBe($second);
});

it('serves a kill switch when the pwa is disabled', function () {
    config()->set('pwa.enabled', false);

    expect($this->get('/sw.js')->assertOk()->getContent())
        ->toContain('registration.unregister()')
        ->not->toContain('__PWA_CONFIG__');
});

it('serves a self-contained offline page', function () {
    $this->installDefaultIcons();
    config()->set('pwa.offline.title', 'Sem ligação');

    $html = $this->get('/offline')->assertOk()->getContent();

    expect($html)
        ->toContain('Sem ligação')
        ->toContain('/pwa/icon-192.png')
        ->not->toContain('<script')
        ->not->toContain('<link');
});

it('uses the background image on the offline page', function () {
    mkdir(public_path('pwa'), recursive: true);
    copy(__DIR__.'/../../resources/assets/icon.png', public_path('pwa/background.png'));
    config()->set('pwa.assets.background_image', 'pwa/background.png');

    expect($this->get('/offline')->getContent())->toContain('background-image: url("/pwa/background.png?v=')
        ->and(injectedConfig($this->get('/sw.js')->getContent())['precache'][0])->toStartWith('/pwa/background.png?v=');
});

it('registers named routes', function () {
    expect(app('router')->has('pwa.sw'))->toBeTrue();
});
