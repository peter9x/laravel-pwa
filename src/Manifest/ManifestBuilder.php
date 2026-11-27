<?php

namespace Peter9x\LaravelPwa\Manifest;

use Peter9x\LaravelPwa\Support\Assets;

class ManifestBuilder
{
    public function __construct(protected Assets $assets) {}

    /**
     * Build the web app manifest from the configuration.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $manifest = (array) config('pwa.manifest', []);

        // Only used for the <meta name="theme-color"> tags.
        unset($manifest['theme_color_dark']);

        $manifest['name'] ??= config('app.name', 'Laravel');
        $manifest['short_name'] ??= $manifest['name'];
        $manifest['start_url'] ??= '/';
        $manifest['scope'] ??= '/';
        $manifest['display'] ??= 'standalone';

        if (empty($manifest['icons'])) {
            $manifest['icons'] = $this->assets->manifestIcons();
        }

        return array_filter($manifest, fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    public function toJson(): string
    {
        return json_encode(
            $this->build(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }
}
