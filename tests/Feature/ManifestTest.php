<?php

it('serves the manifest with the right content type', function () {
    $this->installDefaultIcons();

    $response = $this->get('/manifest.webmanifest')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('application/manifest+json');

    $manifest = json_decode($response->getContent(), true);

    expect($manifest)
        ->name->toBe('Acme')
        ->start_url->toBe('/')
        ->scope->toBe('/')
        ->id->toBe('/')
        ->display->toBe('standalone')
        ->not->toHaveKey('theme_color_dark')
        ->not->toHaveKey('description');
});

it('lists the icons found in the assets folder', function () {
    $this->installDefaultIcons();

    $icons = collect($this->get('/manifest.webmanifest')->json('icons'));

    expect($icons)->toHaveCount(4)
        ->and($icons->where('purpose', 'maskable')->pluck('sizes')->all())->toBe(['192x192', '512x512'])
        ->and($icons->first()['src'])->toStartWith('/pwa/icon-192.png?v=');
});

it('prefers icons declared in the configuration', function () {
    $this->installDefaultIcons();
    config()->set('pwa.manifest.icons', [['src' => '/custom.png', 'sizes' => '512x512', 'type' => 'image/png']]);

    expect($this->get('/manifest.webmanifest')->json('icons'))->toHaveCount(1);
});

it('answers conditional requests with 304', function () {
    $etag = $this->get('/manifest.webmanifest')->headers->get('ETag');

    $this->get('/manifest.webmanifest', ['If-None-Match' => $etag])->assertStatus(304);
});

it('returns 404 when the pwa is disabled', function () {
    config()->set('pwa.enabled', false);

    $this->get('/manifest.webmanifest')->assertNotFound();
});
