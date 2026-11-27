<?php

namespace Peter9x\LaravelPwa\ServiceWorker;

use Peter9x\LaravelPwa\Support\Assets;

class PrecacheResolver
{
    public function __construct(protected Assets $assets) {}

    /**
     * URLs cached when the service worker installs (besides the offline page).
     *
     * @return list<string>
     */
    public function urls(): array
    {
        $urls = [];

        foreach (['icon-192.png', 'icon-512.png'] as $icon) {
            if ($this->assets->exists($icon)) {
                $urls[] = $this->assets->url($icon);
            }
        }

        if ($background = $this->assets->backgroundImageUrl()) {
            $urls[] = $background;
        }

        if (config('pwa.service_worker.precache.vite', true)) {
            $urls = [...$urls, ...$this->viteAssets()];
        }

        foreach ((array) config('pwa.service_worker.precache.urls', []) as $url) {
            $urls[] = (string) $url;
        }

        return array_values(array_unique($urls));
    }

    /**
     * Public path prefix of the Vite build, e.g. "/build/".
     */
    public function buildPath(): string
    {
        return '/'.trim((string) config('pwa.service_worker.precache.build_directory', 'build'), '/').'/';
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

        foreach ($manifest as $chunk) {
            if (! is_array($chunk)) {
                continue;
            }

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
