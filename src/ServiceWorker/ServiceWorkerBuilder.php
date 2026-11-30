<?php

namespace Peter9x\LaravelPwa\ServiceWorker;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Peter9x\LaravelPwa\Pwa;
use Peter9x\LaravelPwa\PwaApp;

class ServiceWorkerBuilder
{
    protected PrecacheResolver $precache;

    public function __construct(protected PwaApp $app, ?PrecacheResolver $precache = null)
    {
        $this->precache = $precache ?? $app->precache();
    }

    /**
     * The complete service worker script.
     */
    public function render(): string
    {
        $config = json_encode(
            $this->config(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        return "self.__PWA_CONFIG__ = {$config};\n\n".$this->template();
    }

    /**
     * A worker that removes itself and its caches (used when the PWA is disabled).
     */
    public function killSwitch(): string
    {
        $prefix = json_encode($this->app->cachePrefix(), JSON_THROW_ON_ERROR);

        return <<<JS
        self.addEventListener('install', () => self.skipWaiting());

        self.addEventListener('activate', (event) => {
            event.waitUntil((async () => {
                const prefix = {$prefix};
                const keys = await caches.keys();
                await Promise.all(
                    keys
                        .filter((key) => key.startsWith(prefix + '-precache-') || key === prefix + '-runtime' || key.startsWith(prefix + '-runtime-'))
                        .map((key) => caches.delete(key)),
                );
                await self.registration.unregister();
                const clients = await self.clients.matchAll({ type: 'window' });
                clients.forEach((client) => client.navigate(client.url));
            })());
        });

        JS;
    }

    /**
     * Configuration injected into the worker.
     *
     * @return array<string, mixed>
     */
    public function config(): array
    {
        $config = $this->baseConfig();

        return ['version' => $this->hash($config)] + $config;
    }

    /**
     * Changes whenever the build, the configuration or the worker itself changes,
     * which is what makes browsers install the new worker after a deploy.
     */
    public function version(): string
    {
        return $this->hash($this->baseConfig());
    }

    /**
     * Runtime caching rules, in the order the worker checks them: the
     * "exclude" patterns (network-only), the "runtime" rules, and the Vite
     * build (cache-first) when no rule covers it.
     *
     * @return list<array{paths: list<string>, destinations: list<string>, strategy: string, cache: string, maxEntries: int|null}>
     */
    public function rules(): array
    {
        $rules = [];
        $exclude = $this->strings($this->app->get('service_worker.exclude', []));

        if ($exclude !== []) {
            $rules[] = $this->rule($exclude, 'network-only');
        }

        foreach ((array) $this->app->get('service_worker.runtime', []) as $rule) {
            $strategy = is_array($rule) ? ($rule['strategy'] ?? null) : null;
            $matches = is_array($rule) ? $this->strings($rule['match'] ?? []) : [];

            if ($matches === [] || ! in_array($strategy, PwaApp::RUNTIME_STRATEGIES, true)) {
                continue;
            }

            $rules[] = $this->rule(
                $matches,
                $strategy,
                isset($rule['cache']) ? (string) $rule['cache'] : null,
                isset($rule['max_entries']) ? max(1, (int) $rule['max_entries']) : null,
            );
        }

        $build = $this->precache->buildPath().'*';

        if ($this->app->get('service_worker.precache.vite', true) && ! in_array($build, array_merge(...array_column($rules, 'paths'), ...[[]]), true)) {
            $rules[] = $this->rule([$build], 'cache-first');
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseConfig(): array
    {
        $rules = $this->rules();
        $networkOnly = array_filter($rules, fn (array $rule) => $rule['strategy'] === 'network-only');

        return [
            'protocol' => Pwa::PROTOCOL,
            'debug' => (bool) config('pwa.debug', false),
            'app' => $this->app->name(),
            'cachePrefix' => $this->app->cachePrefix(),
            'skipWaiting' => $this->app->skipWaiting(),
            'offlineUrl' => $this->app->usesOfflinePage() ? $this->app->offlineUrl() : null,
            'navigation' => [
                'strategy' => $this->app->navigationStrategy(),
                'fallback' => $this->app->navigationFallback(),
                'appShell' => $this->app->usesAppShell() ? $this->app->appShellUrl() : null,
                'allow' => $this->strings($this->app->get('service_worker.navigation.allow', ['/*'])),
                'maxEntries' => max(1, (int) $this->app->get('service_worker.navigation.max_entries', 50)),
            ],
            'buildPath' => $this->precache->buildPath(),
            'precache' => $this->precache->urls(),
            // Paths the worker never touches: every "network-only" path pattern.
            'exclude' => array_values(array_merge(...array_column($networkOnly, 'paths'), ...[[]])),
            'rules' => $rules,
        ];
    }

    /**
     * @param  list<string>  $matches  Path patterns (starting with "/") and request destinations.
     * @return array{paths: list<string>, destinations: list<string>, strategy: string, cache: string, maxEntries: int|null}
     */
    protected function rule(array $matches, string $strategy, ?string $cache = null, ?int $maxEntries = null): array
    {
        $paths = array_values(array_filter($matches, fn (string $match) => str_starts_with($match, '/')));
        $destinations = array_values(array_diff($matches, $paths));

        return [
            'paths' => $paths,
            'destinations' => $destinations,
            'strategy' => $strategy,
            'cache' => Str::slug($cache ?? implode(' ', $matches)) ?: substr(sha1(implode(' ', $matches)), 0, 8),
            'maxEntries' => $maxEntries,
        ];
    }

    /**
     * @return list<string>
     */
    protected function strings(mixed $value): array
    {
        return array_values(array_filter(array_map('strval', Arr::wrap($value)), fn (string $item) => $item !== ''));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function hash(array $config): string
    {
        return substr(sha1(json_encode([
            $config,
            $this->template(),
            (array) $this->app->get('manifest', []),
            (array) $this->app->get('offline', []),
        ], JSON_THROW_ON_ERROR)), 0, 12);
    }

    protected function template(): string
    {
        return (string) file_get_contents(__DIR__.'/../../resources/sw/sw.js');
    }
}
