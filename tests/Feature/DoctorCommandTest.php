<?php

use Illuminate\Support\Facades\Artisan;
use Peter9x\LaravelPwa\Pwa;

function doctorOutput(array $options = []): string
{
    Artisan::call('pwa:doctor', $options);

    return Artisan::output();
}

beforeEach(fn () => config()->set('app.url', 'https://acme.test'));

it('fails on a fresh application', function () {
    $this->artisan('pwa:doctor')->assertFailed();
});

it('passes once everything is installed', function () {
    $this->scaffoldProject();

    $this->artisan('pwa:install')->assertSuccessful();
    $this->artisan('pwa:doctor')->assertSuccessful();
});

it('fails when an icon has the wrong size', function () {
    $this->scaffoldProject();
    $this->artisan('pwa:install')->assertSuccessful();

    copy(public_path('pwa/icon-192.png'), public_path('pwa/icon-512.png'));

    $this->artisan('pwa:doctor')->assertFailed();
});

it('checks the configured paths', function () {
    config()->set('pwa.install', [
        'root_view' => 'resources/views/admin/app.blade.php',
        'entry' => 'resources/js/admin/app.tsx',
        'js_path' => 'resources/js/admin/pwa',
    ]);

    $this->scaffoldProject('resources/views/admin/app.blade.php', 'resources/js/admin/app.tsx');

    $this->artisan('pwa:install')->assertSuccessful();
    $this->artisan('pwa:doctor')->assertSuccessful();

    file_put_contents(resource_path('views/admin/app.blade.php'), '<html><head></head></html>');
    $this->artisan('pwa:doctor')->assertFailed();
});

it('fails without the alias and without published helpers', function () {
    $this->scaffoldProject();
    $this->artisan('pwa:install')->assertSuccessful();

    file_put_contents(base_path('vite.config.js'), 'export default {};');

    expect(doctorOutput())->toContain("The '@laravel-pwa' alias is in the Vite config")->toContain('FAIL');
});

it('accepts up to date published helpers', function () {
    $this->scaffoldProject();
    $this->artisan('pwa:install', ['--publish' => true])->assertSuccessful();

    expect(doctorOutput())->toMatch('/Published helpers in resources\/js\/pwa are up to date \.+ OK/');
});

it('warns when the published helpers come from an older version', function () {
    $this->scaffoldProject();
    $this->artisan('pwa:install', ['--publish' => true])->assertSuccessful();

    // What 0.1 published: no protocol file.
    unlink(resource_path('js/pwa/protocol.ts'));

    expect(doctorOutput())
        ->toMatch('/Published helpers in resources\/js\/pwa are up to date \.+ WARN/')
        ->toContain('protocol 1, the package is at '.Pwa::PROTOCOL);
});

it('reports unknown, deprecated and missing options of the published config', function () {
    $this->scaffoldProject();
    $this->artisan('pwa:install')->assertSuccessful();

    file_put_contents(config_path('pwa.php'), <<<'PHP'
    <?php

    return [
        'enabled' => true,
        'manifest' => ['name' => 'Acme', 'anything_goes_here' => true],
        'service_worker' => ['path' => '/sw.js', 'runtime_max_entries' => 80, 'precahce' => []],
        'apps' => ['kiosk' => ['prefx' => '/kiosk']],
    ];
    PHP);

    expect(doctorOutput())
        ->toContain('typo?): service_worker.precahce, apps.kiosk.prefx.')
        ->toContain('service_worker.runtime_max_entries is no longer used')
        ->toContain('config/pwa.php is older than the package')
        ->toContain('service_worker.navigation')
        ->not->toContain('anything_goes_here');
});

it('fails on an invalid navigation strategy', function () {
    $this->scaffoldProject();
    $this->artisan('pwa:install')->assertSuccessful();

    config()->set('pwa.service_worker.navigation.strategy', 'app-shel');

    expect(doctorOutput())->toMatch('/Navigation strategy and fallback are valid \.+ FAIL/');
});

it('fails when the scope does not cover the start url', function () {
    $this->scaffoldProject();
    $this->artisan('pwa:install')->assertSuccessful();

    config()->set('pwa.service_worker.scope', '/app');

    expect(doctorOutput())->toMatch('/The service worker scope covers the start_url \.+ FAIL/');
});
