<?php

namespace Peter9x\LaravelPwa\Commands;

use Illuminate\Console\Command;
use Peter9x\LaravelPwa\Icons\IconGenerator;
use Peter9x\LaravelPwa\Support\Assets;
use Throwable;

class IconsCommand extends Command
{
    protected $signature = 'pwa:icons
        {source? : Source icon, at least 512x512 (defaults to the "pwa.assets.icon" config value)}
        {--background= : Background colour for maskable / Apple icons and splash screens (defaults to the manifest background colour)}
        {--background-image= : Image used as splash screen background (defaults to "pwa.assets.background_image")}
        {--padding=0.1 : Padding of maskable icons, as a fraction of the size (0.1 keeps the icon inside the safe zone)}
        {--no-splash : Do not generate the iOS splash screens}';

    protected $description = 'Generate the PWA icons and iOS splash screens from a single image';

    public function handle(IconGenerator $generator, Assets $assets): int
    {
        $source = $this->argument('source') ?: config('pwa.assets.icon');

        if (! is_string($source) || $source === '') {
            $this->components->error('No source icon given. Pass a path (php artisan pwa:icons resources/images/icon.png) or set "pwa.assets.icon".');

            return self::FAILURE;
        }

        $backgroundImage = $this->option('background-image');
        $backgroundImage = is_string($backgroundImage) && $backgroundImage !== ''
            ? $this->absolute($backgroundImage)
            : $assets->backgroundImagePath();

        try {
            $files = $generator->generate(
                source: $this->absolute($source),
                background: (string) ($this->option('background') ?: config('pwa.manifest.background_color', '#ffffff')),
                padding: (float) $this->option('padding'),
                backgroundImage: $backgroundImage,
                splash: ! $this->option('no-splash'),
            );
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Generated %d files in public/%s.', count($files), $assets->folder()));

        foreach ($files as $file) {
            $this->components->twoColumnDetail($file, '<fg=green>DONE</>');
        }

        return self::SUCCESS;
    }

    protected function absolute(string $path): string
    {
        return is_file($path) ? $path : base_path($path);
    }
}
