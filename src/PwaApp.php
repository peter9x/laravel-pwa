<?php

namespace Peter9x\LaravelPwa;

use Peter9x\LaravelPwa\Manifest\ManifestBuilder;
use Peter9x\LaravelPwa\ServiceWorker\PrecacheResolver;
use Peter9x\LaravelPwa\ServiceWorker\ServiceWorkerBuilder;
use Peter9x\LaravelPwa\Support\Assets;

/**
 * One PWA of the application: its domain / prefix, manifest, service worker
 * and assets.
 *
 * Without "pwa.apps" there is a single app named "default", described by the
 * top level of config/pwa.php. With "pwa.apps", each entry is an app that
 * inherits whatever it does not set from that top level.
 */
class PwaApp
{
    public const NAVIGATION_STRATEGIES = ['network-first', 'app-shell', 'cache-first'];

    public const NAVIGATION_FALLBACKS = ['offline-page', 'app-shell', 'none'];

    public const RUNTIME_STRATEGIES = ['cache-first', 'stale-while-revalidate', 'network-first', 'network-only'];

    /**
     * @param  array<string, mixed>  $config  The app configuration, inherited values included.
     * @param  array<string, mixed>  $own  Only what the app itself declares.
     * @param  bool  $named  Declared in "pwa.apps" (false: the implicit single app).
     */
    public function __construct(
        protected string $name,
        protected array $config,
        protected array $own,
        protected bool $named = false,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function named(): bool
    {
        return $this->named;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    /**
     * Host the PWA routes are bound to, or null for every domain.
     */
    public function domain(): ?string
    {
        $domain = $this->get('domain');

        return is_string($domain) && $domain !== '' ? $domain : null;
    }

    /**
     * Sub-path the PWA is served from: "" or e.g. "/app".
     */
    public function prefix(): string
    {
        $prefix = trim((string) $this->get('prefix', ''), '/');

        return $prefix === '' ? '' : '/'.$prefix;
    }

    /**
     * Root-relative path inside the prefix.
     */
    public function path(string $path): string
    {
        return $this->prefix().'/'.ltrim($path, '/');
    }

    public function routesEnabled(): bool
    {
        return (bool) $this->get('routes.enabled', true);
    }

    /**
     * Route name: "pwa.{app}.manifest", or "pwa.manifest" for the single app.
     */
    public function routeName(string $route): string
    {
        return $this->named ? "pwa.{$this->name}.{$route}" : "pwa.{$route}";
    }

    public function manifestUrl(): string
    {
        return $this->path((string) $this->get('routes.manifest', '/manifest.webmanifest'));
    }

    public function serviceWorkerUrl(): string
    {
        return $this->path((string) $this->get('service_worker.path', '/sw.js'));
    }

    public function offlineUrl(): string
    {
        return $this->path((string) $this->get('routes.offline', '/offline'));
    }

    /**
     * Scope of the service worker.
     */
    public function scope(): string
    {
        return $this->scoped('service_worker.scope') ?? $this->root();
    }

    public function startUrl(): string
    {
        return $this->scoped('manifest.start_url') ?? $this->root();
    }

    public function manifestScope(): string
    {
        return $this->scoped('manifest.scope') ?? $this->root();
    }

    public function manifestId(): string
    {
        return $this->scoped('manifest.id') ?? $this->startUrl();
    }

    /**
     * Caches are named "{prefix}-precache-{version}" and "{prefix}-runtime-*".
     * Apps declared in "pwa.apps" get their own prefix, so two apps on the
     * same origin never clean up each other's caches.
     */
    public function cachePrefix(): string
    {
        $own = data_get($this->own, 'service_worker.cache_prefix');

        if (is_string($own) && $own !== '') {
            return $own;
        }

        $shared = (string) ($this->get('service_worker.cache_prefix') ?: 'pwa');

        return $this->named ? $shared.'.'.$this->name : $shared;
    }

    public function skipWaiting(): string
    {
        return $this->get('service_worker.skip_waiting') === 'auto' ? 'auto' : 'prompt';
    }

    public function navigationStrategy(): string
    {
        $strategy = $this->get('service_worker.navigation.strategy');

        return in_array($strategy, self::NAVIGATION_STRATEGIES, true) ? $strategy : 'network-first';
    }

    public function navigationFallback(): string
    {
        $fallback = $this->get('service_worker.navigation.fallback');

        return in_array($fallback, self::NAVIGATION_FALLBACKS, true) ? $fallback : 'offline-page';
    }

    public function usesOfflinePage(): bool
    {
        return $this->navigationFallback() === 'offline-page';
    }

    public function usesAppShell(): bool
    {
        return $this->navigationStrategy() === 'app-shell' || $this->navigationFallback() === 'app-shell';
    }

    /**
     * URL of the app shell (whether it is used or not).
     */
    public function appShellUrl(): string
    {
        $shell = $this->get('service_worker.navigation.app_shell');

        return is_string($shell) && $shell !== '' ? $shell : $this->startUrl();
    }

    /**
     * Absolute URL of a root-relative path on the domain of this app
     * (the APP_URL host when the app is not bound to a domain).
     */
    public function url(string $path): string
    {
        $base = (string) config('app.url', 'http://localhost');
        $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($base, PHP_URL_PORT);
        $host = $this->domain() ?? (parse_url($base, PHP_URL_HOST) ?: 'localhost');

        return $scheme.'://'.$host.($port ? ':'.$port : '').'/'.ltrim($path, '/');
    }

    public function assets(): Assets
    {
        return new Assets($this);
    }

    public function manifest(): ManifestBuilder
    {
        return new ManifestBuilder($this);
    }

    public function precache(): PrecacheResolver
    {
        return new PrecacheResolver($this);
    }

    public function serviceWorker(): ServiceWorkerBuilder
    {
        return new ServiceWorkerBuilder($this);
    }

    protected function root(): string
    {
        return $this->prefix() ?: '/';
    }

    /**
     * A URL that depends on the prefix: the value of the app itself, or the
     * inherited one when the app has no prefix (an inherited "/" would be
     * wrong for an app living under "/app").
     */
    protected function scoped(string $key): ?string
    {
        $own = data_get($this->own, $key);

        if (is_string($own) && $own !== '') {
            return $own;
        }

        $shared = $this->get($key);

        return $this->prefix() === '' && is_string($shared) && $shared !== '' ? $shared : null;
    }
}
