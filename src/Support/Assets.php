<?php

namespace Peter9x\LaravelPwa\Support;

use Peter9x\LaravelPwa\PwaApp;

/**
 * Knows where the PWA images live (a single dedicated folder inside public/)
 * and which files the package generates / looks for.
 */
class Assets
{
    /**
     * Manifest icons: [file, size, purpose].
     *
     * @var list<array{0: string, 1: int, 2: string}>
     */
    public const ICONS = [
        ['icon-192.png', 192, 'any'],
        ['icon-512.png', 512, 'any'],
        ['icon-maskable-192.png', 192, 'maskable'],
        ['icon-maskable-512.png', 512, 'maskable'],
    ];

    public const APPLE_TOUCH_ICON = 'apple-touch-icon.png';

    public const FAVICON = 'favicon-32.png';

    /**
     * iOS / iPadOS launch screens (portrait): [css width, css height, pixel ratio].
     *
     * @var list<array{0: int, 1: int, 2: int}>
     */
    public const SPLASH_SCREENS = [
        [440, 956, 3],   // iPhone 16 Pro Max
        [402, 874, 3],   // iPhone 16 Pro
        [430, 932, 3],   // iPhone 16 Plus, 15 Plus / Pro Max, 14 Pro Max
        [393, 852, 3],   // iPhone 16, 15 / 15 Pro, 14 Pro
        [428, 926, 3],   // iPhone 14 Plus, 13 / 12 Pro Max
        [390, 844, 3],   // iPhone 14, 13 / 13 Pro, 12 / 12 Pro
        [375, 812, 3],   // iPhone 13 mini, 12 mini, 11 Pro, XS, X
        [414, 896, 3],   // iPhone 11 Pro Max, XS Max
        [414, 896, 2],   // iPhone 11, XR
        [414, 736, 3],   // iPhone 8 Plus
        [375, 667, 2],   // iPhone SE (2nd / 3rd gen), 8
        [1024, 1366, 2], // iPad Pro 12.9"
        [834, 1194, 2],  // iPad Pro 11"
        [820, 1180, 2],  // iPad Air 10.9"
        [810, 1080, 2],  // iPad 10.2"
        [768, 1024, 2],  // iPad mini, iPad 9.7"
    ];

    public function __construct(protected PwaApp $app) {}

    public function folder(): string
    {
        return trim((string) $this->app->get('assets.path', 'pwa'), '/');
    }

    public function directory(): string
    {
        return public_path($this->folder());
    }

    public function path(string $file): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.$file;
    }

    public function exists(string $file): bool
    {
        return is_file($this->path($file));
    }

    /**
     * Root-relative URL with a cache-busting query string.
     */
    public function url(string $file): string
    {
        return $this->versioned('/'.$this->folder().'/'.$file, $this->path($file));
    }

    public static function splashFile(int $width, int $height, int $ratio): string
    {
        return sprintf('splash-%dx%d.png', $width * $ratio, $height * $ratio);
    }

    /**
     * Icons present on disk, in web app manifest format.
     *
     * @return list<array{src: string, sizes: string, type: string, purpose: string}>
     */
    public function manifestIcons(): array
    {
        $icons = [];

        foreach (self::ICONS as [$file, $size, $purpose]) {
            if ($this->exists($file)) {
                $icons[] = [
                    'src' => $this->url($file),
                    'sizes' => "{$size}x{$size}",
                    'type' => 'image/png',
                    'purpose' => $purpose,
                ];
            }
        }

        return $icons;
    }

    /**
     * Splash screens present on disk.
     *
     * @return list<array{href: string, media: string}>
     */
    public function splashScreens(): array
    {
        $screens = [];

        foreach (self::SPLASH_SCREENS as [$width, $height, $ratio]) {
            $file = self::splashFile($width, $height, $ratio);

            if ($this->exists($file)) {
                $screens[] = [
                    'href' => $this->url($file),
                    'media' => "screen and (device-width: {$width}px) and (device-height: {$height}px) and (-webkit-device-pixel-ratio: {$ratio}) and (orientation: portrait)",
                ];
            }
        }

        return $screens;
    }

    /**
     * URL of the configured background image, or null when not set / missing.
     */
    public function backgroundImageUrl(): ?string
    {
        $path = $this->backgroundImagePath();

        if ($path === null) {
            return null;
        }

        return $this->versioned('/'.ltrim((string) $this->app->get('assets.background_image'), '/'), $path);
    }

    public function backgroundImagePath(): ?string
    {
        $image = $this->app->get('assets.background_image');

        if (! is_string($image) || $image === '') {
            return null;
        }

        $path = public_path(ltrim($image, '/'));

        return is_file($path) ? $path : null;
    }

    protected function versioned(string $url, string $path): string
    {
        $modified = @filemtime($path);

        return $modified ? $url.'?v='.$modified : $url;
    }
}
