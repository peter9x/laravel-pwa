<?php

namespace Peter9x\LaravelPwa\Support;

/**
 * Where the application keeps the files that pwa:install edits and pwa:doctor
 * checks: the root Blade view, the Inertia entry point and the React helpers.
 *
 * Paths come from "pwa.install" (relative to the project root) and can be
 * overridden per call, e.g. by command options.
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

    public function __construct(
        protected ?string $rootView = null,
        protected ?string $entry = null,
        protected ?string $jsPath = null,
    ) {}

    /**
     * Relative path of the root Blade view.
     */
    public function rootView(): string
    {
        return $this->normalize($this->rootView ?? (string) config('pwa.install.root_view', 'resources/views/app.blade.php'));
    }

    /**
     * Relative path of the entry point: the configured one, or the first
     * default that exists (the first default when none exists yet).
     */
    public function entry(): string
    {
        $configured = $this->entry ?? config('pwa.install.entry');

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
        return $this->normalize($this->jsPath ?? (string) config('pwa.install.js_path', 'resources/js/pwa'));
    }

    public function absolute(string $relative): string
    {
        return base_path($relative);
    }

    /**
     * Import specifier of the React helpers, relative to the entry point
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
