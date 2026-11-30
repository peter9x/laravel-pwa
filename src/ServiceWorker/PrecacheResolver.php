<?php

namespace Peter9x\LaravelPwa\ServiceWorker;

use Peter9x\LaravelPwa\PwaApp;

class PrecacheResolver
{
    public function __construct(protected PwaApp $app) {}

    /**
     * URLs cached when the service worker installs (besides the offline page
     * and the app shell).
     *
     * @return list<string>
     */
    public function urls(): array
    {
        $urls = [];
        $assets = $this->app->assets();

        foreach (['icon-192.png', 'icon-512.png'] as $icon) {
            if ($assets->exists($icon)) {
                $urls[] = $assets->url($icon);
            }
        }

        if ($background = $assets->backgroundImageUrl()) {
            $urls[] = $background;
        }

        if ($this->app->get('service_worker.precache.vite', true)) {
            $urls = [...$urls, ...$this->viteAssets()];
        }

        foreach ((array) $this->app->get('service_worker.precache.urls', []) as $url) {
            $urls[] = (string) $url;
        }

        return array_values(array_unique($urls));
    }

    /**
     * Public path prefix of the Vite build, e.g. "/build/".
     */
    public function buildPath(): string
    {
        return '/'.trim((string) $this->app->get('service_worker.precache.build_directory', 'build'), '/').'/';
    }

    /**
     * Every file referenced by the Vite build manifest.
     *
     * @return list<string>
     */
    public function viteAssets(): array
    {
        // The Vite dev server is running: nothing is built, nothing to precache.
        if (is_file(public_path('hot'))) {
            return [];
        }

        $manifest = $this->viteManifest();
        $files = [];

        foreach ($this->selectedChunks($manifest) as $chunk) {
            if (isset($chunk['file']) && is_string($chunk['file'])) {
                $files[] = $chunk['file'];
            }

            foreach (['css', 'assets'] as $key) {
                foreach ((array) ($chunk[$key] ?? []) as $file) {
                    if (is_string($file)) {
                        $files[] = $file;
                    }
                }
            }
        }

        $buildPath = $this->buildPath();

        return array_values(array_unique(array_map(
            fn (string $file) => $buildPath.ltrim($file, '/'),
            $files
        )));
    }

    /**
     * Chunks to precache: the whole build, or only what the configured
     * entries ("precache.vite_entries") reach through static and dynamic imports.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<array<string, mixed>>
     */
    protected function selectedChunks(array $manifest): array
    {
        $chunks = array_filter($manifest, 'is_array');
        $patterns = array_values(array_filter(
            array_map('strval', (array) $this->app->get('service_worker.precache.vite_entries', [])),
            fn (string $pattern) => $pattern !== ''
        ));

        if ($patterns === []) {
            return array_values($chunks);
        }

        $queue = array_keys(array_filter(
            $chunks,
            fn (array $chunk, string|int $key) => $this->matchesAny((string) $key, $patterns)
                || (isset($chunk['src']) && is_string($chunk['src']) && $this->matchesAny($chunk['src'], $patterns)),
            ARRAY_FILTER_USE_BOTH
        ));
        $selected = [];

        while ($queue !== []) {
            $key = (string) array_shift($queue);

            if (isset($selected[$key]) || ! isset($chunks[$key])) {
                continue;
            }

            $selected[$key] = $chunks[$key];

            foreach (['imports', 'dynamicImports'] as $relation) {
                foreach ((array) ($chunks[$key][$relation] ?? []) as $import) {
                    if (is_string($import) && ! isset($selected[$import])) {
                        $queue[] = $import;
                    }
                }
            }
        }

        return array_values($selected);
    }

    /**
     * @param  list<string>  $patterns
     */
    protected function matchesAny(string $value, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (fnmatch($pattern, $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function viteManifest(): array
    {
        $path = $this->viteManifestPath();

        if (! is_file($path)) {
            return [];
        }

        $manifest = json_decode((string) file_get_contents($path), true);

        return is_array($manifest) ? $manifest : [];
    }

    public function viteManifestPath(): string
    {
        return public_path(trim($this->buildPath(), '/').'/manifest.json');
    }
}
