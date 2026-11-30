<?php

namespace Peter9x\LaravelPwa;

use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Peter9x\LaravelPwa\Support\Assets;
use Peter9x\LaravelPwa\Support\Config;

class Pwa
{
    /**
     * Version of the contract between the page and the service worker (the
     * head tags it reads and the messages they exchange). Must match
     * PROTOCOL in resources/js/protocol.ts.
     */
    public const PROTOCOL = 2;

    public function enabled(): bool
    {
        return (bool) config('pwa.enabled', true);
    }

    /**
     * Whether the application declares its PWAs in "pwa.apps".
     */
    public function usesApps(): bool
    {
        return $this->declaredApps() !== [];
    }

    /**
     * Every PWA of the application, keyed by name.
     *
     * @return array<string, PwaApp>
     */
    public function apps(): array
    {
        $shared = array_diff_key((array) config('pwa', []), array_flip(Config::GLOBAL_KEYS));
        $declared = $this->declaredApps();

        if ($declared === []) {
            return ['default' => new PwaApp('default', $shared, $shared)];
        }

        $apps = [];

        foreach ($declared as $name => $own) {
            $apps[(string) $name] = new PwaApp((string) $name, Config::merge($shared, $own), $own, named: true);
        }

        return $apps;
    }

    /**
     * One PWA: the given one, or the default ("pwa.default", else the first).
     */
    public function app(?string $name = null): PwaApp
    {
        $apps = $this->apps();
        $name ??= $this->defaultApp();

        if (! isset($apps[$name])) {
            throw new InvalidArgumentException(sprintf(
                'PWA app [%s] is not defined in config/pwa.php (available: %s).',
                $name, implode(', ', array_keys($apps))
            ));
        }

        return $apps[$name];
    }

    public function defaultApp(): string
    {
        $names = array_keys($this->declaredApps());
        $default = config('pwa.default');

        if ($names === []) {
            return 'default';
        }

        return is_string($default) && $default !== '' ? $default : (string) $names[0];
    }

    /**
     * The web app manifest as an array.
     *
     * @return array<string, mixed>
     */
    public function manifest(?string $app = null): array
    {
        return $this->app($app)->manifest()->build();
    }

    /**
     * Current service worker / cache version.
     */
    public function version(?string $app = null): string
    {
        return $this->app($app)->serviceWorker()->version();
    }

    public function assets(?string $app = null): Assets
    {
        return $this->app($app)->assets();
    }

    public function manifestUrl(?string $app = null): string
    {
        return $this->app($app)->manifestUrl();
    }

    public function serviceWorkerUrl(?string $app = null): string
    {
        return $this->app($app)->serviceWorkerUrl();
    }

    public function scope(?string $app = null): string
    {
        return $this->app($app)->scope();
    }

    /**
     * Tags for the document <head> (the @pwaHead Blade directive).
     *
     * Contains no inline script, so it is safe under a strict CSP.
     */
    public function head(?string $app = null): HtmlString
    {
        if (! $this->enabled()) {
            return new HtmlString('');
        }

        $app = $this->app($app);
        $assets = $app->assets();
        $manifest = $app->manifest()->build();
        $name = (string) ($manifest['short_name'] ?? $manifest['name'] ?? config('app.name'));
        $themeColor = $manifest['theme_color'] ?? null;
        $themeColorDark = $app->get('manifest.theme_color_dark');

        $tags = [
            $this->tag('link', ['rel' => 'manifest', 'href' => $app->manifestUrl()]),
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

        if ($assets->exists(Assets::APPLE_TOUCH_ICON)) {
            $tags[] = $this->tag('link', ['rel' => 'apple-touch-icon', 'href' => $assets->url(Assets::APPLE_TOUCH_ICON)]);
        }

        foreach ($assets->splashScreens() as $screen) {
            $tags[] = $this->tag('link', ['rel' => 'apple-touch-startup-image', 'media' => $screen['media'], 'href' => $screen['href']]);
        }

        // Read by registerPwa() (resources/js/register.ts) to register the service worker.
        $tags[] = $this->tag('meta', [
            'name' => 'pwa-sw',
            'content' => $app->serviceWorkerUrl(),
            'data-scope' => $app->scope(),
            'data-app' => $app->name(),
            'data-protocol' => (string) self::PROTOCOL,
        ]);

        // Read by <InstallPrompt />.
        $tags[] = $this->tag('meta', array_filter([
            'name' => 'pwa-install-prompt',
            'content' => $app->get('install_prompt.enabled', true) ? 'true' : 'false',
            'data-delay' => (string) max(0, (int) $app->get('install_prompt.delay', 0)),
            'data-remind-after-days' => (string) max(0, (int) $app->get('install_prompt.remind_after_days', 14)),
            'data-icon' => $assets->exists('icon-192.png') ? $assets->url('icon-192.png') : null,
            'data-app' => $app->name(),
        ], fn ($value) => $value !== null));

        return new HtmlString(implode("\n", $tags));
    }

    /**
     * @return array<array-key, array<string, mixed>>
     */
    protected function declaredApps(): array
    {
        return array_filter((array) config('pwa.apps', []), 'is_array');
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
