<?php

namespace Peter9x\LaravelPwa\Support;

use Peter9x\LaravelPwa\Pwa;
use Peter9x\LaravelPwa\PwaApp;

/**
 * Where the application keeps the files that pwa:install edits and pwa:doctor
 * checks: the root Blade view, the entry point, the Vite / TypeScript /
 * Tailwind configuration and (when published) the frontend helpers.
 *
 * Paths come from the "install" option of the app (relative to the project
 * root) and can be overridden per call, e.g. by command options.
 */
class InstallPaths
{
    /**
     * Entry points looked for, in order, when "pwa.install.entry" is null.
     */
    public const DEFAULT_ENTRIES = [
        'resources/js/app.tsx',
        'resources/js/app.jsx',
        'resources/js/app.ts',
        'resources/js/app.js',
    ];

    /**
     * Import alias of the frontend helpers and the folder it points to.
     */
    public const ALIAS = '@laravel-pwa';

    public const ALIAS_TARGET = 'vendor/peter9x/laravel-pwa/resources/js';

    public const VITE_CONFIGS = ['vite.config.ts', 'vite.config.js', 'vite.config.mts', 'vite.config.mjs'];

    protected PwaApp $app;

    public function __construct(
        protected ?string $rootView = null,
        protected ?string $entry = null,
        protected ?string $jsPath = null,
        ?PwaApp $app = null,
    ) {
        $this->app = $app ?? app(Pwa::class)->app();
    }

    /**
     * Relative path of the root Blade view.
     */
    public function rootView(): string
    {
        return $this->normalize($this->rootView ?? (string) $this->app->get('install.root_view', 'resources/views/app.blade.php'));
    }

    /**
     * Relative path of the entry point: the configured one, or the first
     * default that exists (the first default when none exists yet).
     */
    public function entry(): string
    {
        $configured = $this->entry ?? $this->app->get('install.entry');

        if (is_string($configured) && $configured !== '') {
            return $this->normalize($configured);
        }

        foreach (self::DEFAULT_ENTRIES as $candidate) {
            if (is_file(base_path($candidate))) {
                return $candidate;
            }
        }

        return self::DEFAULT_ENTRIES[0];
    }

    /**
     * Relative path of the folder that holds the React helpers.
     */
    public function jsPath(): string
    {
        return $this->normalize($this->jsPath ?? (string) $this->app->get('install.js_path', 'resources/js/pwa'));
    }

    public function absolute(string $relative): string
    {
        return base_path($relative);
    }

    /**
     * Whether the project has its own copy of the helpers ("pwa:install
     * --publish", or an installation made with 0.1).
     */
    public function hasPublishedHelpers(): bool
    {
        return is_file($this->absolute($this->jsPath().'/register.ts'));
    }

    /**
     * Relative path of the Vite configuration file, when there is one.
     */
    public function viteConfig(): ?string
    {
        foreach (self::VITE_CONFIGS as $candidate) {
            if (is_file(base_path($candidate))) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Import specifier of the helpers for the entry point: the published
     * copy when there is one, the "@laravel-pwa" alias otherwise.
     */
    public function importSpecifier(): string
    {
        return $this->hasPublishedHelpers() ? $this->importFromEntry() : self::ALIAS;
    }

    /**
     * Import specifier of the published helpers, relative to the entry point
     * (e.g. "./pwa" or "../pwa").
     */
    public function importFromEntry(): string
    {
        $from = explode('/', dirname($this->entry()));
        $to = explode('/', $this->jsPath());

        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        $up = array_filter($from, fn (string $segment) => $segment !== '' && $segment !== '.');
        $prefix = $up === [] ? './' : str_repeat('../', count($up));

        return $prefix.implode('/', $to);
    }

    protected function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        if (str_starts_with($path, base_path().'/')) {
            $path = substr($path, strlen(base_path()) + 1);
        }

        return trim($path, '/');
    }
}
