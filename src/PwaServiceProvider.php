<?php

namespace Peter9x\LaravelPwa;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Peter9x\LaravelPwa\Commands\DoctorCommand;
use Peter9x\LaravelPwa\Commands\IconsCommand;
use Peter9x\LaravelPwa\Commands\InstallCommand;
use Peter9x\LaravelPwa\Support\Assets;
use Peter9x\LaravelPwa\Support\InstallPaths;

class PwaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/pwa.php', 'pwa');

        $this->app->singleton(Assets::class);
        $this->app->singleton(Pwa::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'pwa');

        if (config('pwa.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/pwa.php');
        }

        Blade::directive('pwaHead', fn () => '<?php echo app(\\'.Pwa::class.'::class)->head(); ?>');

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                IconsCommand::class,
                DoctorCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/pwa.php' => config_path('pwa.php'),
            ], 'pwa-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/pwa'),
            ], 'pwa-views');

            $this->publishes([
                __DIR__.'/../stubs/js/pwa' => base_path((new InstallPaths)->jsPath()),
            ], 'pwa-react');

            $this->publishes([
                __DIR__.'/../resources/assets/pwa' => public_path(trim((string) config('pwa.assets.path', 'pwa'), '/')),
            ], 'pwa-assets');
        }
    }
}
