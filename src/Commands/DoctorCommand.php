<?php

namespace Peter9x\LaravelPwa\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Peter9x\LaravelPwa\Pwa;
use Peter9x\LaravelPwa\PwaApp;
use Peter9x\LaravelPwa\Support\Assets;
use Peter9x\LaravelPwa\Support\Config;
use Peter9x\LaravelPwa\Support\InstallPaths;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DoctorCommand extends Command
{
    protected $signature = 'pwa:doctor
        {--app= : Only check this PWA, a key of "pwa.apps" (default: all of them)}
        {--view= : Root Blade view to check (default: install.root_view)}
        {--entry= : Entry point to check (default: install.entry)}
        {--js-path= : Folder of the published helpers (default: install.js_path)}';

    protected $description = 'Check that the application meets the PWA installability requirements';

    protected int $errors = 0;

    protected int $warnings = 0;

    public function handle(Pwa $pwa): int
    {
        try {
            $apps = $this->option('app') ? [$pwa->app($this->option('app'))] : array_values($pwa->apps());
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Checking the PWA setup');

        $this->check('PWA is enabled', $pwa->enabled(), 'Set PWA_ENABLED=true (pwa.enabled).');
        $this->checkPublishedConfig();

        if ($pwa->usesApps() && is_string(config('pwa.default')) && config('pwa.default') !== '') {
            $this->check(
                'The default app exists',
                isset($pwa->apps()[config('pwa.default')]),
                'pwa.default ['.config('pwa.default').'] is not a key of pwa.apps.',
            );
        }

        foreach ($apps as $app) {
            if ($pwa->usesApps()) {
                $this->newLine();
                $this->components->info("App [{$app->name()}]".($app->domain() ? " on {$app->domain()}" : '').($app->prefix() ? " under {$app->prefix()}" : ''));
            }

            $this->checkApp($app, $pwa);
        }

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

    /**
     * Compare the published config/pwa.php with the one of the package.
     */
    protected function checkPublishedConfig(): void
    {
        $path = config_path('pwa.php');

        if (! is_file($path)) {
            return;
        }

        $published = require $path;

        if (! is_array($published)) {
            $this->check('config/pwa.php returns an array', false, 'The published config file is broken.');

            return;
        }

        $unknown = Config::unknownKeys($published);

        $this->check(
            'config/pwa.php has no unknown options',
            $unknown === [],
            'Not used by the package (typo?): '.implode(', ', $unknown).'.',
            warning: true,
        );

        foreach (Config::deprecatedKeys($published) as $key => $hint) {
            $this->check("config/pwa.php: {$key} is no longer used", false, ucfirst($hint).'.', warning: true);
        }

        $missing = Config::missingKeys($published);

        if ($missing !== []) {
            $this->components->twoColumnDetail('config/pwa.php is older than the package', '<fg=blue;options=bold>INFO</>');
            $this->line('    <fg=gray>→ Using the default value of: '.implode(', ', $missing).'.</>');
        }
    }

    protected function checkApp(PwaApp $app, Pwa $pwa): void
    {
        $manifest = $app->manifest()->build();
        $assets = $app->assets();

        $url = $app->url('/');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');

        $this->check(
            'Served from a secure origin',
            str_starts_with($url, 'https://') || $local,
            "The app is served from [{$url}] (APP_URL): service workers only run on HTTPS (or localhost).",
            warning: ! app()->isProduction(),
        );

        $this->check('Manifest has a name', ! empty($manifest['name']), 'Set manifest.name.');
        $this->check(
            'Manifest short_name fits the home screen (12 characters or fewer)',
            mb_strlen((string) ($manifest['short_name'] ?? '')) <= 12,
            'Set a shorter manifest.short_name (PWA_SHORT_NAME), longer names get truncated.',
            warning: true,
        );
        $this->check(
            'Manifest display mode is installable',
            in_array($manifest['display'] ?? null, ['standalone', 'fullscreen', 'minimal-ui', 'window-controls-overlay'], true),
            'Set manifest.display to "standalone".',
        );
        $this->check(
            'start_url is inside the manifest scope',
            str_starts_with($app->startUrl(), $app->manifestScope()),
            "manifest.start_url [{$app->startUrl()}] must start with manifest.scope [{$app->manifestScope()}].",
        );
        $this->check(
            'The service worker scope covers the start_url',
            str_starts_with($app->startUrl(), $app->scope()),
            "service_worker.scope [{$app->scope()}] does not cover manifest.start_url [{$app->startUrl()}]: the app would open without a service worker.",
        );

        $this->checkServiceWorkerConfig($app);

        if (empty($app->get('manifest.icons'))) {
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

        if ($app->get('assets.background_image')) {
            $this->check(
                'Background image exists',
                $assets->backgroundImagePath() !== null,
                'assets.background_image points to a missing file in public/.',
            );
        }

        if ($app->get('service_worker.precache.vite', true)) {
            $this->check(
                'Vite build found (app shell is precached)',
                $app->precache()->viteAssets() !== [],
                is_file(public_path('hot'))
                    ? 'The Vite dev server is running: assets are only precached after "npm run build".'
                    : 'Run "npm run build": without it the app shell is not available offline.',
                warning: true,
            );
        }

        $this->checkRoutes($app, $pwa);
        $this->checkFrontend($app);
    }

    protected function checkServiceWorkerConfig(PwaApp $app): void
    {
        $strategy = $app->get('service_worker.navigation.strategy');
        $fallback = $app->get('service_worker.navigation.fallback');

        $this->check(
            'Navigation strategy and fallback are valid',
            in_array($strategy, PwaApp::NAVIGATION_STRATEGIES, true) && in_array($fallback, PwaApp::NAVIGATION_FALLBACKS, true),
            'service_worker.navigation: strategy must be one of ['.implode(', ', PwaApp::NAVIGATION_STRATEGIES)
                .'] and fallback one of ['.implode(', ', PwaApp::NAVIGATION_FALLBACKS).'].',
        );

        $invalid = [];

        foreach ((array) $app->get('service_worker.runtime', []) as $index => $rule) {
            if (! is_array($rule) || empty($rule['match']) || ! in_array($rule['strategy'] ?? null, PwaApp::RUNTIME_STRATEGIES, true)) {
                $invalid[] = "#{$index}";
            }
        }

        $this->check(
            'Runtime caching rules are valid',
            $invalid === [],
            'service_worker.runtime rule(s) '.implode(', ', $invalid).' are ignored: each needs a "match" and a "strategy" in ['.implode(', ', PwaApp::RUNTIME_STRATEGIES).'].',
        );

        if (! in_array($app->get('service_worker.skip_waiting', 'prompt'), ['prompt', 'auto'], true)) {
            $this->check('skip_waiting is valid', false, 'service_worker.skip_waiting must be "prompt" or "auto".');
        }
    }

    /**
     * The routes answer on the domain of the app (and only there), and the
     * app shell can be cached.
     */
    protected function checkRoutes(PwaApp $app, Pwa $pwa): void
    {
        if (! $app->routesEnabled()) {
            $this->check('PWA routes are registered', false, 'routes.enabled is false: serve the manifest and the service worker yourself.', warning: true);

            return;
        }

        if ($app->domain() !== null && str_contains($app->domain(), '{')) {
            $this->check('Routes answer on the app domain', false, "Not checked: the domain [{$app->domain()}] has parameters.", warning: true);

            return;
        }

        $endpoints = ['Manifest' => $app->manifestUrl(), 'Service worker' => $app->serviceWorkerUrl()];

        if ($app->usesOfflinePage()) {
            $endpoints['Offline page'] = $app->offlineUrl();
        }

        if ($pwa->enabled()) {
            foreach ($endpoints as $label => $path) {
                $response = $this->request($app->url($path));

                $this->check(
                    "{$label} answers at {$app->url($path)}",
                    $response?->getStatusCode() === 200,
                    'Got '.($response ? 'HTTP '.$response->getStatusCode() : 'an error').': is another route or a file in public/ taking this URL?',
                );
            }
        }

        if ($app->domain() !== null) {
            $leaks = [];

            foreach ($this->otherHosts($app, $pwa) as $host) {
                foreach ($endpoints as $path) {
                    $url = str_replace('://'.$app->domain(), '://'.$host, $app->url($path));

                    if ($this->routedApp($url) === $app->name()) {
                        $leaks[] = $url;
                    }
                }
            }

            $this->check(
                'Routes only answer on the app domain',
                $leaks === [],
                'Also served at: '.implode(', ', $leaks).'.',
            );
        }

        if ($app->usesAppShell()) {
            $shell = $app->url($app->appShellUrl());
            $response = $this->request($shell);
            $status = $response?->getStatusCode();

            $this->check(
                "App shell answers 200 at {$shell}",
                $status === 200,
                match (true) {
                    $response === null => 'The request failed.',
                    $response->isRedirection() => "It redirects (HTTP {$status}) to {$response->headers->get('Location')}: the app shell must be public, a redirect cannot be cached.",
                    default => "Got HTTP {$status}: set service_worker.navigation.app_shell to a URL that answers 200 without redirecting.",
                },
            );

            $this->check(
                'The service worker scope covers the app shell',
                str_starts_with($app->appShellUrl(), $app->scope()),
                "service_worker.navigation.app_shell [{$app->appShellUrl()}] is outside service_worker.scope [{$app->scope()}].",
            );
        }
    }

    protected function checkFrontend(PwaApp $app): void
    {
        $paths = new InstallPaths($this->option('view'), $this->option('entry'), $this->option('js-path'), $app);
        $view = $paths->absolute($paths->rootView());

        $this->check(
            '@pwaHead is in the root view',
            is_file($view) && str_contains((string) file_get_contents($view), '@pwaHead'),
            "Add @pwaHead inside the <head> of {$paths->rootView()} (or set install.root_view).",
            warning: ! is_file($view),
        );

        if ($paths->hasPublishedHelpers()) {
            $register = (string) file_get_contents($paths->absolute($paths->jsPath().'/register.ts'));
            $protocolFile = $paths->absolute($paths->jsPath().'/protocol.ts');
            $protocol = is_file($protocolFile) && preg_match('/PROTOCOL\s*=\s*(\d+)/', (string) file_get_contents($protocolFile), $matches)
                ? (int) $matches[1]
                : 1;

            $this->check(
                "Published helpers in {$paths->jsPath()} are up to date",
                $protocol === Pwa::PROTOCOL && ! str_contains($register, '@inertiajs/react'),
                "They were published by an older version (protocol {$protocol}, the package is at ".Pwa::PROTOCOL.'). '
                    ."Run \"php artisan pwa:install --publish --force\", or delete {$paths->jsPath()} and import from '".InstallPaths::ALIAS."' (see UPGRADE.md).",
                warning: true,
            );
        } else {
            $config = $paths->viteConfig();

            $this->check(
                "The '".InstallPaths::ALIAS."' alias is in the Vite config",
                $config !== null && str_contains((string) file_get_contents(base_path($config)), InstallPaths::ALIAS),
                'Run "php artisan pwa:install", or add resolve.alias[\''.InstallPaths::ALIAS."'] = '/".InstallPaths::ALIAS_TARGET."' to ".($config ?? 'vite.config.js').'.',
            );
        }

        $entry = $paths->absolute($paths->entry());
        $hasEntry = is_file($entry);

        $this->check(
            'registerPwa() is called in the entry point',
            $hasEntry && str_contains((string) file_get_contents($entry), 'registerPwa'),
            "Add to {$paths->entry()}: import { registerPwa } from '{$paths->importSpecifier()}'; registerPwa(); (or set install.entry).",
            warning: ! $hasEntry,
        );
    }

    /**
     * Run a GET request through the application, as a browser would.
     */
    protected function request(string $url): ?Response
    {
        try {
            return app(Kernel::class)->handle(Request::create($url, 'GET'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Name of the PWA whose route answers the URL, if any.
     */
    protected function routedApp(string $url): ?string
    {
        try {
            $name = Route::getRoutes()->match(Request::create($url, 'GET'))->defaults['pwaApp'] ?? null;

            return is_string($name) ? $name : null;
        } catch (HttpExceptionInterface) {
            return null;
        }
    }

    /**
     * Hosts the routes of the app must not answer on: the APP_URL host and
     * the domains of the other apps.
     *
     * @return list<string>
     */
    protected function otherHosts(PwaApp $app, Pwa $pwa): array
    {
        $hosts = [(string) parse_url((string) config('app.url'), PHP_URL_HOST)];

        foreach ($pwa->apps() as $other) {
            if ($other->domain() !== null && ! str_contains($other->domain(), '{')) {
                $hosts[] = $other->domain();
            }
        }

        return array_values(array_unique(array_filter($hosts, fn (string $host) => $host !== '' && $host !== $app->domain())));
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
