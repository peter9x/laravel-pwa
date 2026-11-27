<?php

namespace Peter9x\LaravelPwa\Tests;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as Orchestra;
use Peter9x\LaravelPwa\PwaServiceProvider;

abstract class TestCase extends Orchestra
{
    protected string $sandbox;

    protected function setUp(): void
    {
        $this->sandbox = sys_get_temp_dir().'/laravel-pwa-tests-'.bin2hex(random_bytes(6));

        parent::setUp();
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [PwaServiceProvider::class];
    }

    /**
     * Run every test against a throw-away application directory.
     */
    protected function defineEnvironment($app): void
    {
        $files = new Filesystem;

        foreach (['public', 'resources/js', 'resources/views', 'config'] as $directory) {
            $files->ensureDirectoryExists($this->sandbox.'/'.$directory);
        }

        // Keep the framework working directories, sandbox everything else.
        $storage = $app->storagePath();
        $bootstrap = $app->bootstrapPath();

        $app->setBasePath($this->sandbox);
        $app->useStoragePath($storage);
        $app->useBootstrapPath($bootstrap);
        $app->usePublicPath($this->sandbox.'/public');
        $app->useConfigPath($this->sandbox.'/config');

        $app['config']->set('app.name', 'Acme');
        $app['config']->set('pwa.manifest.name', 'Acme');
        $app['config']->set('pwa.manifest.short_name', 'Acme');
    }

    protected function installDefaultIcons(): void
    {
        (new Filesystem)->copyDirectory(__DIR__.'/../resources/assets/pwa', public_path('pwa'));
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    protected function writeViteManifest(array $manifest): void
    {
        (new Filesystem)->ensureDirectoryExists(public_path('build'));

        file_put_contents(public_path('build/manifest.json'), json_encode($manifest));
    }
}
