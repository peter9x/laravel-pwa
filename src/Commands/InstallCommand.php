<?php

namespace Peter9x\LaravelPwa\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Peter9x\LaravelPwa\Support\Assets;
use Peter9x\LaravelPwa\Support\InstallPaths;

class InstallCommand extends Command
{
    protected $signature = 'pwa:install
        {--force : Overwrite files that already exist}
        {--no-patch : Do not edit the root Blade view and the app entry point}
        {--view= : Root Blade view to patch (default: pwa.install.root_view)}
        {--entry= : Inertia entry point to patch (default: pwa.install.entry)}
        {--js-path= : Folder for the React helpers (default: pwa.install.js_path)}';

    protected $description = 'Install the PWA scaffolding: config, React helpers and default icons';

    public function handle(Filesystem $files, Assets $assets): int
    {
        $force = (bool) $this->option('force');
        $paths = new InstallPaths($this->option('view'), $this->option('entry'), $this->option('js-path'));

        $this->publish($files, __DIR__.'/../../config/pwa.php', config_path('pwa.php'), 'config/pwa.php', $force);
        $this->publishDirectory($files, __DIR__.'/../../stubs/js/pwa', $paths->absolute($paths->jsPath()), $paths->jsPath(), $force);
        $this->publishDirectory($files, __DIR__.'/../../resources/assets/pwa', $assets->directory(), 'public/'.$assets->folder(), $force);

        $headPatched = false;
        $entryPatched = false;

        if (! $this->option('no-patch')) {
            $headPatched = $this->patchRootView($files, $paths);
            $entryPatched = $this->patchEntryPoint($files, $paths);
        }

        $this->newLine();
        $this->components->info('PWA scaffolding installed.');

        $steps = [];

        if (! $headPatched) {
            $steps[] = "Add <fg=yellow>@pwaHead</> inside the <head> of your root Blade view ({$paths->rootView()}).";
        }

        if (! $entryPatched) {
            $steps[] = "Call <fg=yellow>registerPwa()</> in {$paths->entry()}: <fg=gray>import { registerPwa } from '{$paths->importFromEntry()}';</>";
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
    protected function patchRootView(Filesystem $files, InstallPaths $paths): bool
    {
        $path = $paths->absolute($paths->rootView());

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
        $this->components->twoColumnDetail($paths->rootView(), '<fg=green>@pwaHead ADDED</>');

        return true;
    }

    /**
     * Import and call registerPwa() in the Inertia entry point.
     */
    protected function patchEntryPoint(Filesystem $files, InstallPaths $paths): bool
    {
        $path = $paths->absolute($paths->entry());

        if (! $files->exists($path)) {
            return false;
        }

        $contents = $files->get($path);

        if (str_contains($contents, 'registerPwa')) {
            return true;
        }

        $files->put($path, "import { registerPwa } from '{$paths->importFromEntry()}';\n".rtrim($contents)."\n\nregisterPwa();\n");
        $this->components->twoColumnDetail($paths->entry(), '<fg=green>registerPwa() ADDED</>');

        return true;
    }
}
