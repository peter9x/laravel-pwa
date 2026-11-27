<?php

use Illuminate\Support\Facades\Blade;
use Peter9x\LaravelPwa\Facades\Pwa;

it('renders the head tags through the blade directive', function () {
    $this->installDefaultIcons();

    $html = Blade::render('@pwaHead');

    expect($html)
        ->toContain('<link rel="manifest" href="/manifest.webmanifest">')
        ->toContain('<meta name="theme-color" content="#4f46e5">')
        ->toContain('<meta name="apple-mobile-web-app-title" content="Acme">')
        ->toContain('<link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png?v=')
        ->toContain('<meta name="pwa-sw" content="/sw.js" data-scope="/">')
        ->not->toContain('<script');
});

it('renders light and dark theme colours', function () {
    config()->set('pwa.manifest.theme_color_dark', '#111827');

    expect((string) Pwa::head())
        ->toContain('<meta name="theme-color" content="#4f46e5" media="(prefers-color-scheme: light)">')
        ->toContain('<meta name="theme-color" content="#111827" media="(prefers-color-scheme: dark)">');
});

it('escapes configuration values', function () {
    config()->set('pwa.manifest.short_name', 'A "quoted" <name>');

    expect((string) Pwa::head())->toContain('content="A &quot;quoted&quot; &lt;name&gt;"');
});

it('renders nothing when disabled', function () {
    config()->set('pwa.enabled', false);

    expect(Blade::render('@pwaHead'))->toBe('');
});
