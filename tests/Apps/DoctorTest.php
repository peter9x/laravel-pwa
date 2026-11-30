<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

function appDoctor(array $options = []): array
{
    $status = Artisan::call('pwa:doctor', $options);

    return [$status, Artisan::output()];
}

beforeEach(function () {
    $this->scaffoldProject('resources/views/checkin.blade.php', 'resources/js/checkin/app.tsx');
    $this->artisan('pwa:install', ['--app' => 'checkin'])->assertSuccessful();
});

it('checks one app on its domain', function () {
    Route::domain('checkin.acme.test')->get('/', fn () => 'shell');

    [$status, $output] = appDoctor(['--app' => 'checkin']);

    expect($output)
        ->toContain('App [checkin] on checkin.acme.test')
        ->toMatch('/Manifest answers at https:\/\/checkin\.acme\.test\/manifest\.webmanifest \.+ OK/')
        ->toMatch('/Service worker answers at https:\/\/checkin\.acme\.test\/sw\.js \.+ OK/')
        ->toMatch('/Routes only answer on the app domain \.+ OK/')
        ->toMatch('/App shell answers 200 at https:\/\/checkin\.acme\.test\/ \.+ OK/')
        ->not->toContain('App [site]')
        ->and($status)->toBe(0);
});

it('fails when the app shell redirects', function () {
    Route::domain('checkin.acme.test')->get('/', fn () => redirect('/login'));

    [$status, $output] = appDoctor(['--app' => 'checkin']);

    expect($output)
        ->toMatch('/App shell answers 200 at https:\/\/checkin\.acme\.test\/ \.+ FAIL/')
        ->toContain('It redirects (HTTP 302)')
        ->and($status)->toBe(1);
});

it('fails when the app shell does not exist', function () {
    [$status, $output] = appDoctor(['--app' => 'checkin']);

    expect($output)->toContain('Got HTTP 404')->and($status)->toBe(1);
});

it('fails when the routes of an app leak to other domains', function () {
    Route::domain('checkin.acme.test')->get('/', fn () => 'shell');

    // What an application had to do by hand before 0.2: a route on every domain.
    Route::get('/checkin.webmanifest', fn () => '{}')->defaults('pwaApp', 'checkin');
    config()->set('pwa.apps.checkin.routes.manifest', '/checkin.webmanifest');

    [$status, $output] = appDoctor(['--app' => 'checkin']);

    expect($output)
        ->toMatch('/Routes only answer on the app domain \.+ FAIL/')
        ->toContain('Also served at: https://acme.test/checkin.webmanifest')
        ->and($status)->toBe(1);
});

it('checks every app by default', function () {
    [, $output] = appDoctor();

    expect($output)->toContain('App [site]')->toContain('App [checkin]')->toContain('App [admin] under /admin');
});

it('rejects an unknown app', function () {
    $this->artisan('pwa:doctor', ['--app' => 'nope'])->assertFailed();
});
