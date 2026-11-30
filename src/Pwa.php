<?php

namespace Peter9x\LaravelPwa;

use Illuminate\Support\HtmlString;
use Peter9x\LaravelPwa\Manifest\ManifestBuilder;
use Peter9x\LaravelPwa\ServiceWorker\ServiceWorkerBuilder;
use Peter9x\LaravelPwa\Support\Assets;

class Pwa
{
    public function __construct(
        protected Assets $assets,
        protected ManifestBuilder $manifest,
        protected ServiceWorkerBuilder $serviceWorker,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('pwa.enabled', true);
    }

    /**
     * The web app manifest as an array.
     *
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        return $this->manifest->build();
    }

    /**
     * Current service worker / cache version.
     */
    public function version(): string
    {
        return $this->serviceWorker->version();
    }

    public function assets(): Assets
    {
        return $this->assets;
    }

    public function manifestUrl(): string
    {
        return (string) config('pwa.routes.manifest', '/manifest.webmanifest');
    }

    public function serviceWorkerUrl(): string
    {
        return (string) config('pwa.service_worker.path', '/sw.js');
    }

    public function scope(): string
    {
        return (string) config('pwa.service_worker.scope', '/');
    }

    /**
     * Tags for the document <head> (the @pwaHead Blade directive).
     *
     * Contains no inline script, so it is safe under a strict CSP.
     */
    public function head(): HtmlString
    {
        if (! $this->enabled()) {
            return new HtmlString('');
        }

        $manifest = $this->manifest();
        $name = (string) ($manifest['short_name'] ?? $manifest['name'] ?? config('app.name'));
        $themeColor = $manifest['theme_color'] ?? null;
        $themeColorDark = config('pwa.manifest.theme_color_dark');

        $tags = [
            $this->tag('link', ['rel' => 'manifest', 'href' => $this->manifestUrl()]),
        ];

        if ($themeColor && $themeColorDark) {
            $tags[] = $this->tag('meta', ['name' => 'theme-color', 'content' => $themeColor, 'media' => '(prefers-color-scheme: light)']);
            $tags[] = $this->tag('meta', ['name' => 'theme-color', 'content' => $themeColorDark, 'media' => '(prefers-color-scheme: dark)']);
        } elseif ($themeColor) {
            $tags[] = $this->tag('meta', ['name' => 'theme-color', 'content' => $themeColor]);
        }

        $tags[] = $this->tag('meta', ['name' => 'mobile-web-app-capable', 'content' => 'yes']);
        $tags[] = $this->tag('meta', ['name' => 'apple-mobile-web-app-capable', 'content' => 'yes']);
        $tags[] = $this->tag('meta', ['name' => 'apple-mobile-web-app-status-bar-style', 'content' => 'default']);
        $tags[] = $this->tag('meta', ['name' => 'apple-mobile-web-app-title', 'content' => $name]);

        if ($this->assets->exists(Assets::APPLE_TOUCH_ICON)) {
            $tags[] = $this->tag('link', ['rel' => 'apple-touch-icon', 'href' => $this->assets->url(Assets::APPLE_TOUCH_ICON)]);
        }

        foreach ($this->assets->splashScreens() as $screen) {
            $tags[] = $this->tag('link', ['rel' => 'apple-touch-startup-image', 'media' => $screen['media'], 'href' => $screen['href']]);
        }

        // Read by resources/js/pwa/register.ts to register the service worker.
        $tags[] = $this->tag('meta', ['name' => 'pwa-sw', 'content' => $this->serviceWorkerUrl(), 'data-scope' => $this->scope()]);

        // Read by <InstallPrompt /> (resources/js/pwa).
        $tags[] = $this->tag('meta', array_filter([
            'name' => 'pwa-install-prompt',
            'content' => config('pwa.install_prompt.enabled', true) ? 'true' : 'false',
            'data-delay' => (string) max(0, (int) config('pwa.install_prompt.delay', 0)),
            'data-remind-after-days' => (string) max(0, (int) config('pwa.install_prompt.remind_after_days', 14)),
            'data-icon' => $this->assets->exists('icon-192.png') ? $this->assets->url('icon-192.png') : null,
        ], fn ($value) => $value !== null));

        return new HtmlString(implode("\n", $tags));
    }

    /**
     * @param  array<string, string>  $attributes
     */
    protected function tag(string $name, array $attributes): string
    {
        $html = '';

        foreach ($attributes as $attribute => $value) {
            $html .= ' '.$attribute.'="'.e($value).'"';
        }

        return "<{$name}{$html}>";
    }
}
