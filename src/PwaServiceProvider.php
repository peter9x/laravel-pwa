<?php

namespace Peter9x\LaravelPwa;

use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Peter9x\LaravelPwa\Commands\DoctorCommand;
use Peter9x\LaravelPwa\Commands\IconsCommand;
use Peter9x\LaravelPwa\Commands\InstallCommand;
use Peter9x\LaravelPwa\Manifest\ManifestBuilder;
use Peter9x\LaravelPwa\ServiceWorker\PrecacheResolver;
use Peter9x\LaravelPwa\ServiceWorker\ServiceWorkerBuilder;
use Peter9x\LaravelPwa\Support\Assets;
use Peter9x\LaravelPwa\Support\Config;
use Peter9x\LaravelPwa\Support\InstallPaths;

class PwaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigDeep();

        $this->app->singleton(Pwa::class);

        // Resolved from the container, these describe the default app.
        $this->app->bind(Assets::class, fn ($app) => $app->make(Pwa::class)->app()->assets());
        $this->app->bind(ManifestBuilder::class, fn ($app) => $app->make(Pwa::class)->app()->manifest());
        $this->app->bind(PrecacheResolver::class, fn ($app) => $app->make(Pwa::class)->app()->precache());
        $this->app->bind(ServiceWorkerBuilder::class, fn ($app) => $app->make(Pwa::class)->app()->serviceWorker());
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'pwa');
        $this->loadRoutesFrom(__DIR__.'/../routes/pwa.php');

        Blade::directive('pwaHead', fn ($expression) => '<?php echo app(\\'.Pwa::class.'::class)->head('.$expression.'); ?>');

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

            // "pwa-react" is the 0.1 name of the tag.
            $this->publishes([
                __DIR__.'/../resources/js' => base_path((new InstallPaths)->jsPath()),
            ], ['pwa-js', 'pwa-react']);

            $this->publishes([
                __DIR__.'/../resources/assets/pwa' => $this->app->make(Pwa::class)->app()->assets()->directory(),
            ], 'pwa-assets');
        }
    }

    /**
     * Like mergeConfigFrom(), but recursive: options added to a section
     * ("service_worker", "routes"...) after the config file was published
     * still get their default value.
     */
    protected function mergeConfigDeep(): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make('config');

        $config->set('pwa', Config::merge(Config::defaults(), (array) $config->get('pwa', [])));
    }
}
