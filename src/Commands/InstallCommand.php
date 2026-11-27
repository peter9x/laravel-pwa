<?php

namespace Peter9x\LaravelPwa\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Peter9x\LaravelPwa\Support\Assets;

class InstallCommand extends Command
{
    protected $signature = 'pwa:install
        {--force : Overwrite files that already exist}
        {--no-patch : Do not edit the root Blade view and the app entry point}';

    protected $description = 'Install the PWA scaffolding: config, React helpers and default icons';

    public function handle(Filesystem $files, Assets $assets): int
    {
        $force = (bool) $this->option('force');

        $this->publish($files, __DIR__.'/../../config/pwa.php', config_path('pwa.php'), 'config/pwa.php', $force);
        $this->publishDirectory($files, __DIR__.'/../../stubs/js/pwa', resource_path('js/pwa'), 'resources/js/pwa', $force);
        $this->publishDirectory($files, __DIR__.'/../../resources/assets/pwa', $assets->directory(), 'public/'.$assets->folder(), $force);

        $headPatched = false;
        $entryPatched = false;

        if (! $this->option('no-patch')) {
            $headPatched = $this->patchRootView($files);
            $entryPatched = $this->patchEntryPoint($files);
        }

        $this->newLine();
        $this->components->info('PWA scaffolding installed.');

        $steps = [];

        if (! $headPatched) {
            $steps[] = 'Add <fg=yellow>@pwaHead</> inside the <head> of your root Blade view (resources/views/app.blade.php).';
        }

        if (! $entryPatched) {
            $steps[] = "Call <fg=yellow>registerPwa()</> in resources/js/app.tsx: <fg=gray>import { registerPwa } from './pwa';</>";
        }

        $steps[] = 'Render <fg=yellow><InstallPrompt /></>, <fg=yellow><UpdatePrompt /></> and <fg=yellow><OfflineIndicator /></> in your main layout.';
        $steps[] = 'Generate your own icons: <fg=yellow>php artisan pwa:icons path/to/icon.png</>';
        $steps[] = 'Review <fg=yellow>config/pwa.php</>, then run <fg=yellow>php artisan pwa:doctor</>.';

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
     * Add @pwaHead to the root Inertia view.
     */
    protected function patchRootView(Filesystem $files): bool
    {
        $path = resource_path('views/app.blade.php');

        if (! $files->exists($path)) {
            return false;
        }

        $contents = $files->get($path);

        if (str_contains($contents, '@pwaHead')) {
            return true;
        }

        $patched = preg_replace('/^([ \t]*)<\/head>/mi', "$1    @pwaHead\n$1</head>", $contents, 1, $count);

        if (! $count || $patched === null) {
            return false;
        }

        $files->put($path, $patched);
        $this->components->twoColumnDetail('resources/views/app.blade.php', '<fg=green>@pwaHead ADDED</>');

        return true;
    }

    /**
     * Import and call registerPwa() in the Inertia entry point.
     */
    protected function patchEntryPoint(Filesystem $files): bool
    {
        foreach (['app.tsx', 'app.jsx', 'app.ts', 'app.js'] as $entry) {
            $path = resource_path('js/'.$entry);

            if (! $files->exists($path)) {
                continue;
            }

            $contents = $files->get($path);

            if (str_contains($contents, 'registerPwa')) {
                return true;
            }

            $files->put($path, "import { registerPwa } from './pwa';\n".rtrim($contents)."\n\nregisterPwa();\n");
            $this->components->twoColumnDetail('resources/js/'.$entry, '<fg=green>registerPwa() ADDED</>');

            return true;
        }

        return false;
    }
}
