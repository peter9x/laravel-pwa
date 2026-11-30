<?php

namespace Peter9x\LaravelPwa\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Peter9x\LaravelPwa\Pwa;
use Peter9x\LaravelPwa\PwaApp;
use Peter9x\LaravelPwa\Support\InstallPaths;

class InstallCommand extends Command
{
    protected $signature = 'pwa:install
        {--app= : PWA to install, a key of "pwa.apps" (default: the default app)}
        {--force : Overwrite files that already exist}
        {--no-patch : Do not edit the root Blade view, the entry point and the Vite / TypeScript / Tailwind configuration}
        {--publish : Copy the frontend helpers into the project instead of importing them from the package}
        {--view= : Root Blade view to patch (default: install.root_view)}
        {--entry= : Entry point to patch (default: install.entry)}
        {--js-path= : Folder for the published helpers, with --publish (default: install.js_path)}';

    protected $description = 'Install the PWA scaffolding: config, frontend helpers and default icons';

    public function handle(Filesystem $files, Pwa $pwa): int
    {
        try {
            $app = $pwa->app($this->option('app'));
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $patch = ! $this->option('no-patch');
        $paths = new InstallPaths($this->option('view'), $this->option('entry'), $this->option('js-path'), $app);
        $assets = $app->assets();

        $this->publish($files, __DIR__.'/../../config/pwa.php', config_path('pwa.php'), 'config/pwa.php', $force);
        $this->publishDirectory($files, __DIR__.'/../../resources/assets/pwa', $assets->directory(), 'public/'.$assets->folder(), $force);

        if ($this->option('publish')) {
            $this->publishDirectory($files, __DIR__.'/../../resources/js', $paths->absolute($paths->jsPath()), $paths->jsPath(), $force);
        }

        $steps = [];

        // A published copy (now, or by an installation made with 0.1) is
        // imported with a relative path and needs no alias.
        if (! $paths->hasPublishedHelpers()) {
            $steps = $this->configureAlias($files, $paths, $patch);
        }

        $directive = $app->named() && $app->name() !== $pwa->defaultApp() ? "@pwaHead('{$app->name()}')" : '@pwaHead';

        if (! $patch || ! $this->patchRootView($files, $paths, $directive)) {
            $steps[] = "Add <fg=yellow>{$directive}</> inside the <head> of your root Blade view ({$paths->rootView()}).";
        }

        if (! $patch || ! $this->patchEntryPoint($files, $paths, $app, $pwa)) {
            $steps[] = "Call <fg=yellow>registerPwa()</> in {$paths->entry()}: <fg=gray>import { registerPwa } from '{$paths->importSpecifier()}';</>";
        }

        $this->newLine();
        $this->components->info('PWA scaffolding installed.');

        $from = $paths->importSpecifier();
        $appOption = $app->named() ? " --app={$app->name()}" : '';

        $steps[] = "Render <fg=yellow><InstallPrompt /></>, <fg=yellow><UpdatePrompt /></> and <fg=yellow><OfflineIndicator /></> (from '{$from}') in your main layout.";
        $steps[] = "Generate your own icons: <fg=yellow>php artisan pwa:icons path/to/icon.png{$appOption}</>";
        $steps[] = "Review <fg=yellow>config/pwa.php</>, then run <fg=yellow>php artisan pwa:doctor{$appOption}</>.";

        $this->components->bulletList($steps);

        return self::SUCCESS;
    }

    protected function publish(Filesystem $files, string $from, string $to, string $label, bool $force): void
    {
        if ($files->exists($to) && ! $force) {
            $this->components->twoColumnDetail($label, '<fg=yellow>SKIPPED (exists)</>');

            return;
        }

        $files->ensureDirectoryExists(dirname($to));
        $files->copy($from, $to);

        $this->components->twoColumnDetail($label, '<fg=green>PUBLISHED</>');
    }

    protected function publishDirectory(Filesystem $files, string $from, string $to, string $label, bool $force): void
    {
        foreach ($files->allFiles($from) as $file) {
            $relative = $file->getRelativePathname();

            $this->publish($files, $file->getPathname(), $to.DIRECTORY_SEPARATOR.$relative, $label.'/'.str_replace('\\', '/', $relative), $force);
        }
    }

    /**
     * Make "@laravel-pwa" resolve to the helpers shipped in vendor/, for
     * Vite, TypeScript and Tailwind. Returns the steps left to do by hand.
     *
     * @return list<string>
     */
    protected function configureAlias(Filesystem $files, InstallPaths $paths, bool $patch): array
    {
        $alias = InstallPaths::ALIAS;
        $target = InstallPaths::ALIAS_TARGET;
        $steps = [];

        if (! $patch || ! $this->patchViteConfig($files, $paths)) {
            $steps[] = "Add the alias to your Vite config: <fg=gray>resolve: { alias: { '{$alias}': '/{$target}' } }</>";
        }

        if ($files->exists(base_path('tsconfig.json')) && (! $patch || ! $this->patchTsConfig($files))) {
            $steps[] = "Add to \"paths\" in tsconfig.json: <fg=gray>\"{$alias}\": [\"./{$target}/index.ts\"], \"{$alias}/*\": [\"./{$target}/*\"]</>";
        }

        if (! $patch || ! $this->patchTailwind($files)) {
            $steps[] = "Tailwind: scan the components of the package, e.g. <fg=gray>@source '../../{$target}';</> in resources/css/app.css (v4) or <fg=gray>'./{$target}/**/*.tsx'</> in \"content\" (v3).";
        }

        return $steps;
    }

    protected function patchViteConfig(Filesystem $files, InstallPaths $paths): bool
    {
        $config = $paths->viteConfig();

        if ($config === null) {
            return false;
        }

        $contents = $files->get(base_path($config));

        if (str_contains($contents, InstallPaths::ALIAS)) {
            return true;
        }

        $entry = "'".InstallPaths::ALIAS."': '/".InstallPaths::ALIAS_TARGET."',";

        $patched = preg_replace('/\balias\s*:\s*\{/', "$0\n            {$entry}", $contents, 1, $count);

        if (! $count) {
            $patched = preg_replace('/\bresolve\s*:\s*\{/', "$0\n        alias: {\n            {$entry}\n        },", $contents, 1, $count);
        }

        if (! $count) {
            $patched = preg_replace('/defineConfig\(\s*\{/', "$0\n    resolve: {\n        alias: {\n            {$entry}\n        },\n    },", $contents, 1, $count);
        }

        if (! $count || $patched === null) {
            return false;
        }

        $files->put(base_path($config), $patched);
        $this->components->twoColumnDetail($config, '<fg=green>'.InstallPaths::ALIAS.' ALIAS ADDED</>');

        return true;
    }

    protected function patchTsConfig(Filesystem $files): bool
    {
        $path = base_path('tsconfig.json');
        $contents = $files->get($path);

        if (str_contains($contents, InstallPaths::ALIAS)) {
            return true;
        }

        $alias = InstallPaths::ALIAS;
        $target = './'.InstallPaths::ALIAS_TARGET;

        $patched = preg_replace(
            '/^([ \t]*)"paths"\s*:\s*\{/m',
            "$0\n$1    \"{$alias}\": [\"{$target}/index.ts\"],\n$1    \"{$alias}/*\": [\"{$target}/*\"],",
            $contents, 1, $count
        );

        if (! $count || $patched === null) {
            return false;
        }

        $files->put($path, $patched);
        $this->components->twoColumnDetail('tsconfig.json', '<fg=green>PATHS ADDED</>');

        return true;
    }

    /**
     * Tailwind 4 ignores vendor/ (it is in .gitignore): register the
     * components of the package as a source.
     */
    protected function patchTailwind(Filesystem $files): bool
    {
        $path = resource_path('css/app.css');

        if (! $files->exists($path)) {
            return false;
        }

        $contents = $files->get($path);

        if (str_contains($contents, InstallPaths::ALIAS_TARGET)) {
            return true;
        }

        $patched = preg_replace(
            '/^@import\s+[\'"]tailwindcss[\'"][^;]*;[ \t]*$/m',
            "$0\n@source '../../".InstallPaths::ALIAS_TARGET."';",
            $contents, 1, $count
        );

        if (! $count || $patched === null) {
            return false;
        }

        $files->put($path, $patched);
        $this->components->twoColumnDetail('resources/css/app.css', '<fg=green>@source ADDED</>');

        return true;
    }

    /**
     * Add @pwaHead to the root view.
     */
    protected function patchRootView(Filesystem $files, InstallPaths $paths, string $directive): bool
    {
        $path = $paths->absolute($paths->rootView());

        if (! $files->exists($path)) {
            return false;
        }

        $contents = $files->get($path);

        if (str_contains($contents, '@pwaHead')) {
            return true;
        }

        $patched = preg_replace('/^([ \t]*)<\/head>/mi', "$1    {$directive}\n$1</head>", $contents, 1, $count);

        if (! $count || $patched === null) {
            return false;
        }

        $files->put($path, $patched);
        $this->components->twoColumnDetail($paths->rootView(), "<fg=green>{$directive} ADDED</>");

        return true;
    }

    /**
     * Import and call registerPwa() in the entry point, plus the Inertia
     * integration when the project uses @inertiajs/react.
     */
    protected function patchEntryPoint(Filesystem $files, InstallPaths $paths, PwaApp $app, Pwa $pwa): bool
    {
        $path = $paths->absolute($paths->entry());

        if (! $files->exists($path)) {
            return false;
        }

        $contents = $files->get($path);

        if (str_contains($contents, 'registerPwa')) {
            return true;
        }

        $from = $paths->importSpecifier();
        $options = $app->named() && $app->name() !== $pwa->defaultApp() ? "{ app: '{$app->name()}' }" : '';

        $imports = "import { registerPwa } from '{$from}';\n";
        $calls = "registerPwa({$options});\n";

        if ($this->usesInertiaReact($files)) {
            $imports .= "import { registerInertiaOffline } from '{$from}/inertia';\n";
            $calls .= "registerInertiaOffline();\n";
        }

        $files->put($path, $imports.rtrim($contents)."\n\n".$calls);
        $this->components->twoColumnDetail($paths->entry(), '<fg=green>registerPwa() ADDED</>');

        return true;
    }

    protected function usesInertiaReact(Filesystem $files): bool
    {
        $path = base_path('package.json');

        if (! $files->exists($path)) {
            return false;
        }

        $package = json_decode($files->get($path), true);

        return isset($package['dependencies']['@inertiajs/react']) || isset($package['devDependencies']['@inertiajs/react']);
    }
}
