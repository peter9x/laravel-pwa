<?php

namespace Peter9x\LaravelPwa\ServiceWorker;

class ServiceWorkerBuilder
{
    public function __construct(protected PrecacheResolver $precache) {}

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
        $prefix = json_encode($this->cachePrefix().'-', JSON_THROW_ON_ERROR);

        return <<<JS
        self.addEventListener('install', () => self.skipWaiting());

        self.addEventListener('activate', (event) => {
            event.waitUntil((async () => {
                const keys = await caches.keys();
                await Promise.all(keys.filter((key) => key.startsWith({$prefix})).map((key) => caches.delete(key)));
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
     * @return array<string, mixed>
     */
    protected function baseConfig(): array
    {
        return [
            'debug' => (bool) config('pwa.debug', false),
            'cachePrefix' => $this->cachePrefix(),
            'offlineUrl' => (string) config('pwa.routes.offline', '/offline'),
            'buildPath' => $this->precache->buildPath(),
            'precache' => $this->precache->urls(),
            'exclude' => array_values(array_map('strval', (array) config('pwa.service_worker.exclude', []))),
            'runtimeMaxEntries' => (int) config('pwa.service_worker.runtime_max_entries', 80),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function hash(array $config): string
    {
        return substr(sha1(json_encode([
            $config,
            $this->template(),
            (array) config('pwa.manifest', []),
            (array) config('pwa.offline', []),
        ], JSON_THROW_ON_ERROR)), 0, 12);
    }

    protected function cachePrefix(): string
    {
        return (string) config('pwa.service_worker.cache_prefix', 'pwa');
    }

    protected function template(): string
    {
        return (string) file_get_contents(__DIR__.'/../../resources/sw/sw.js');
    }
}
