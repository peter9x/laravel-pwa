<?php

namespace Peter9x\LaravelPwa\Commands;

use Illuminate\Console\Command;
use Peter9x\LaravelPwa\Pwa;
use Peter9x\LaravelPwa\ServiceWorker\PrecacheResolver;
use Peter9x\LaravelPwa\Support\Assets;
use Peter9x\LaravelPwa\Support\InstallPaths;

class DoctorCommand extends Command
{
    protected $signature = 'pwa:doctor
        {--view= : Root Blade view to check (default: pwa.install.root_view)}
        {--entry= : Inertia entry point to check (default: pwa.install.entry)}
        {--js-path= : Folder of the React helpers (default: pwa.install.js_path)}';

    protected $description = 'Check that the application meets the PWA installability requirements';

    protected int $errors = 0;

    protected int $warnings = 0;

    public function handle(Pwa $pwa, Assets $assets, PrecacheResolver $precache): int
    {
        $manifest = $pwa->manifest();

        $this->components->info('Checking the PWA setup');

        $this->check('PWA is enabled', $pwa->enabled(), 'Set PWA_ENABLED=true (pwa.enabled).');

        $url = (string) config('app.url');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');

        $this->check(
            'Served from a secure origin',
            str_starts_with($url, 'https://') || $local,
            "APP_URL is [{$url}]: service workers only run on HTTPS (or localhost).",
            warning: ! app()->isProduction(),
        );

        $this->check('Manifest has a name', ! empty($manifest['name']), 'Set pwa.manifest.name.');
        $this->check(
            'Manifest short_name fits the home screen (12 characters or fewer)',
            mb_strlen((string) ($manifest['short_name'] ?? '')) <= 12,
            'Set a shorter pwa.manifest.short_name (PWA_SHORT_NAME), longer names get truncated.',
            warning: true,
        );
        $this->check(
            'Manifest display mode is installable',
            in_array($manifest['display'] ?? null, ['standalone', 'fullscreen', 'minimal-ui', 'window-controls-overlay'], true),
            'Set pwa.manifest.display to "standalone".',
        );
        $this->check(
            'start_url is inside the scope',
            str_starts_with((string) ($manifest['start_url'] ?? '/'), (string) ($manifest['scope'] ?? '/')),
            'pwa.manifest.start_url must start with pwa.manifest.scope.',
        );

        if (empty(config('pwa.manifest.icons'))) {
            foreach (Assets::ICONS as [$file, $size, $purpose]) {
                $this->checkImage($assets, $file, $size, warning: $purpose === 'maskable');
            }
        } else {
            $this->check('Manifest declares custom icons', true, '');
        }

        $this->checkImage($assets, Assets::APPLE_TOUCH_ICON, 180, warning: true);

        $this->check(
            'iOS splash screens are generated',
            $assets->splashScreens() !== [],
            'Optional: run "php artisan pwa:icons <icon>" to generate them.',
            warning: true,
        );

        if (config('pwa.assets.background_image')) {
            $this->check(
                'Background image exists',
                $assets->backgroundImagePath() !== null,
                'pwa.assets.background_image points to a missing file in public/.',
            );
        }

        if (config('pwa.service_worker.precache.vite', true)) {
            $this->check(
                'Vite build found (app shell is precached)',
                $precache->viteAssets() !== [],
                is_file(public_path('hot'))
                    ? 'The Vite dev server is running: assets are only precached after "npm run build".'
                    : 'Run "npm run build": without it the app shell is not available offline.',
                warning: true,
            );
        }

        $paths = new InstallPaths($this->option('view'), $this->option('entry'), $this->option('js-path'));
        $view = $paths->absolute($paths->rootView());

        $this->check(
            '@pwaHead is in the root view',
            is_file($view) && str_contains((string) file_get_contents($view), '@pwaHead'),
            "Add @pwaHead inside the <head> of {$paths->rootView()} (or set pwa.install.root_view).",
            warning: ! is_file($view),
        );

        $this->check(
            'React helpers are installed',
            is_file($paths->absolute($paths->jsPath().'/register.ts')),
            "Run \"php artisan pwa:install\" to publish {$paths->jsPath()} (or set pwa.install.js_path).",
        );

        $entry = $paths->absolute($paths->entry());
        $hasEntry = is_file($entry);

        $this->check(
            'registerPwa() is called in the entry point',
            $hasEntry && str_contains((string) file_get_contents($entry), 'registerPwa'),
            "Add to {$paths->entry()}: import { registerPwa } from '{$paths->importFromEntry()}'; registerPwa(); (or set pwa.install.entry).",
            warning: ! $hasEntry,
        );

        $this->newLine();

        if ($this->errors > 0) {
            $this->components->error("{$this->errors} problem(s) and {$this->warnings} warning(s) found.");

            return self::FAILURE;
        }

        $this->components->info($this->warnings > 0
            ? "Installable, with {$this->warnings} warning(s)."
            : 'Everything looks good.');

        return self::SUCCESS;
    }

    protected function checkImage(Assets $assets, string $file, int $size, bool $warning = false): void
    {
        $label = "public/{$assets->folder()}/{$file} ({$size}x{$size})";

        if (! $assets->exists($file)) {
            $this->check($label, false, 'Missing: run "php artisan pwa:icons <icon>".', $warning);

            return;
        }

        $dimensions = @getimagesize($assets->path($file));

        $this->check(
            $label,
            $dimensions !== false && $dimensions[0] === $size && $dimensions[1] === $size,
            'Wrong dimensions: run "php artisan pwa:icons <icon>".',
            $warning,
        );
    }

    protected function check(string $label, bool $passed, string $hint, bool $warning = false): void
    {
        if ($passed) {
            $this->components->twoColumnDetail($label, '<fg=green;options=bold>OK</>');

            return;
        }

        if ($warning) {
            $this->warnings++;
            $this->components->twoColumnDetail($label, '<fg=yellow;options=bold>WARN</>');
        } else {
            $this->errors++;
            $this->components->twoColumnDetail($label, '<fg=red;options=bold>FAIL</>');
        }

        $this->line("    <fg=gray>→ {$hint}</>");
    }
}
