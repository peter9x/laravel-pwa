<?php

use Peter9x\LaravelPwa\Facades\Pwa;
use Peter9x\LaravelPwa\Support\Assets;

beforeEach(function () {
    $this->source = __DIR__.'/../../resources/assets/icon.png';
});

it('generates icons with the right dimensions', function () {
    $this->artisan('pwa:icons', ['source' => $this->source, '--no-splash' => true])->assertSuccessful();

    foreach (Assets::ICONS as [$file, $size]) {
        expect(getimagesize(public_path("pwa/{$file}")))->{0}->toBe($size)->{1}->toBe($size);
    }

    expect(getimagesize(public_path('pwa/apple-touch-icon.png')))->{0}->toBe(180)
        ->and(glob(public_path('pwa/splash-*.png')))->toBeEmpty();
});

it('generates splash screens and links them in the head', function () {
    $this->artisan('pwa:icons', ['source' => $this->source, '--background' => '#112233'])->assertSuccessful();

    $splash = public_path('pwa/splash-1179x2556.png');

    expect(glob(public_path('pwa/splash-*.png')))->toHaveCount(count(Assets::SPLASH_SCREENS))
        ->and(getimagesize($splash))->{0}->toBe(1179)->{1}->toBe(2556);

    // Top-left pixel is the background colour.
    $color = imagecolorat(imagecreatefrompng($splash), 0, 0) & 0xFFFFFF;
    expect($color)->toBe(0x112233);

    expect((string) Pwa::head())
        ->toContain('rel="apple-touch-startup-image"')
        ->toContain('(device-width: 393px) and (device-height: 852px) and (-webkit-device-pixel-ratio: 3)');
});

it('uses the background image for splash screens', function () {
    // A plain red image as background.
    $background = $this->sandbox.'/background.png';
    $image = imagecreatetruecolor(600, 600);
    imagefilledrectangle($image, 0, 0, 599, 599, imagecolorallocate($image, 255, 0, 0));
    imagepng($image, $background);

    $this->artisan('pwa:icons', ['source' => $this->source, '--background-image' => $background])->assertSuccessful();

    $color = imagecolorat(imagecreatefrompng(public_path('pwa/splash-750x1334.png')), 5, 5) & 0xFFFFFF;

    expect($color)->toBe(0xFF0000);
});

it('rejects a source icon that is too small', function () {
    $small = $this->sandbox.'/small.png';
    imagepng(imagecreatetruecolor(100, 100), $small);

    $this->artisan('pwa:icons', ['source' => $small])->assertFailed();
});

it('fails without a source icon', function () {
    $this->artisan('pwa:icons')->assertFailed();
});

it('falls back to the configured source icon', function () {
    config()->set('pwa.assets.icon', $this->source);

    $this->artisan('pwa:icons', ['--no-splash' => true])->assertSuccessful();

    expect(public_path('pwa/icon-512.png'))->toBeFile();
});
