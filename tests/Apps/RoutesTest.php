<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Peter9x\LaravelPwa\Facades\Pwa;

function swConfig(string $script): array
{
    preg_match('/^self\.__PWA_CONFIG__ = (.+);$/m', $script, $matches);

    return json_decode($matches[1], true);
}

it('names the routes after the app', function () {
    $router = app('router');

    expect($router->has(['pwa.site.manifest', 'pwa.site.sw', 'pwa.site.offline']))->toBeTrue()
        ->and($router->has(['pwa.checkin.manifest', 'pwa.checkin.sw']))->toBeTrue()
        ->and($router->has(['pwa.admin.manifest', 'pwa.admin.sw']))->toBeTrue()
        ->and($router->has('pwa.sw'))->toBeFalse();
});

it('only registers the offline route for the offline-page fallback', function () {
    expect(app('router')->has('pwa.checkin.offline'))->toBeFalse()
        ->and(app('router')->has('pwa.admin.offline'))->toBeFalse();

    $this->get('/admin/offline')->assertNotFound();
    $this->get('/offline')->assertOk();
});

it('serves each app on its own domain', function () {
    expect($this->get('https://checkin.acme.test/manifest.webmanifest')->assertOk()->json('name'))->toBe('Check-in')
        ->and($this->get('https://acme.test/manifest.webmanifest')->assertOk()->json('name'))->toBe('Site')
        ->and($this->get('https://other.test/manifest.webmanifest')->assertOk()->json('name'))->toBe('Site');

    expect(swConfig($this->get('https://checkin.acme.test/sw.js')->getContent())['app'])->toBe('checkin')
        ->and(swConfig($this->get('https://acme.test/sw.js')->getContent())['app'])->toBe('site');
});

it('binds the routes to the domain of the app', function () {
    expect(Route::getRoutes()->getByName('pwa.checkin.sw')->getDomain())->toBe('checkin.acme.test')
        ->and(Route::getRoutes()->getByName('pwa.site.sw')->getDomain())->toBeNull();
});

it('serves an app under its prefix', function () {
    $manifest = $this->get('/admin/manifest.webmanifest')->assertOk()->json();
    $response = $this->get('/admin/sw.js')->assertOk();

    expect($manifest)
        ->name->toBe('Admin')
        ->start_url->toBe('/admin')
        ->scope->toBe('/admin')
        ->id->toBe('/admin')
        ->and($response->headers->get('Service-Worker-Allowed'))->toBe('/admin')
        ->and(swConfig($response->getContent())['app'])->toBe('admin');
});

it('inherits what an app does not set', function () {
    expect($this->get('/admin/manifest.webmanifest')->json('theme_color'))->toBe('#123456')
        ->and(Pwa::app('checkin')->get('service_worker.navigation.allow'))->toBe(['/*'])
        ->and(Pwa::app('checkin')->get('service_worker.precache.build_directory'))->toBe('build');
});

it('gives each app its own caches', function () {
    expect(Pwa::app('site')->cachePrefix())->toBe('pwa.site')
        ->and(Pwa::app('admin')->cachePrefix())->toBe('pwa.admin');

    config()->set('pwa.apps.admin.service_worker.cache_prefix', 'backoffice');

    expect(Pwa::app('admin')->cachePrefix())->toBe('backoffice');
});

it('uses the first app by default, or the configured one', function () {
    expect(Pwa::defaultApp())->toBe('site')
        ->and(Pwa::manifest()['name'])->toBe('Site');

    config()->set('pwa.default', 'checkin');

    expect(Pwa::manifest()['name'])->toBe('Check-in')
        ->and(Pwa::manifest('admin')['name'])->toBe('Admin');
});

it('rejects an app that does not exist', function () {
    Pwa::app('nope');
})->throws(InvalidArgumentException::class, 'PWA app [nope] is not defined');

it('renders the head of the given app', function () {
    $this->installDefaultIcons('pwa/checkin');

    expect(Blade::render("@pwaHead('checkin')"))
        ->toContain('<meta name="apple-mobile-web-app-title" content="Check-in">')
        ->toContain('<link rel="apple-touch-icon" href="/pwa/checkin/apple-touch-icon.png?v=')
        ->toContain('<meta name="pwa-sw" content="/sw.js" data-scope="/" data-app="checkin" data-protocol="2">');

    expect(Blade::render("@pwaHead('admin')"))
        ->toContain('<link rel="manifest" href="/admin/manifest.webmanifest">')
        ->toContain('<meta name="pwa-sw" content="/admin/sw.js" data-scope="/admin" data-app="admin" data-protocol="2">');

    expect(Blade::render('@pwaHead'))->toContain('data-app="site"');
});

it('describes the navigation of each app to its worker', function () {
    $this->writeViteManifest([
        'resources/js/checkin/app.tsx' => ['file' => 'assets/checkin-1.js'],
        'resources/js/app.tsx' => ['file' => 'assets/app-1.js'],
    ]);

    $checkin = swConfig($this->get('https://checkin.acme.test/sw.js')->getContent());
    // Absolute URLs: the test client stays on the host of the previous request.
    $site = swConfig($this->get('https://acme.test/sw.js')->getContent());
    $admin = swConfig($this->get('https://acme.test/admin/sw.js')->getContent());

    expect($checkin)
        ->offlineUrl->toBeNull()
        ->precache->toBe(['/build/assets/checkin-1.js'])
        ->and($checkin['navigation'])->toMatchArray(['strategy' => 'app-shell', 'fallback' => 'app-shell', 'appShell' => '/'])
        ->and($site['offlineUrl'])->toBe('/offline')
        ->and($site['navigation'])->toMatchArray(['strategy' => 'network-first', 'fallback' => 'offline-page', 'appShell' => null])
        ->and($site['precache'])->toHaveCount(2)
        ->and($admin['navigation'])->toMatchArray(['strategy' => 'network-first', 'fallback' => 'none', 'appShell' => null]);
});

it('generates the icons of one app', function () {
    $this->artisan('pwa:icons', ['source' => __DIR__.'/../../resources/assets/icon.png', '--app' => 'checkin', '--no-splash' => true])
        ->assertSuccessful();

    expect(public_path('pwa/checkin/icon-512.png'))->toBeFile()
        ->and(public_path('pwa/icon-512.png'))->not->toBeFile();

    $this->artisan('pwa:icons', ['source' => __DIR__.'/../../resources/assets/icon.png', '--app' => 'nope'])->assertFailed();
});

it('installs one app', function () {
    $this->scaffoldProject('resources/views/checkin.blade.php', 'resources/js/checkin/app.tsx');

    $this->artisan('pwa:install', ['--app' => 'checkin'])->assertSuccessful();

    expect(public_path('pwa/checkin/icon-192.png'))->toBeFile()
        ->and(file_get_contents(resource_path('views/checkin.blade.php')))->toContain("@pwaHead('checkin')")
        ->and(file_get_contents(resource_path('js/checkin/app.tsx')))
        ->toStartWith("import { registerPwa } from '@laravel-pwa';\n")
        ->toEndWith("\nregisterPwa({ app: 'checkin' });\n");
});
