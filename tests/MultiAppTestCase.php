<?php

namespace Peter9x\LaravelPwa\Tests;

/**
 * An application with three PWAs: one on every domain, one bound to a
 * domain (a single-page app) and one under a prefix.
 */
abstract class MultiAppTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.url', 'https://acme.test');
        $app['config']->set('pwa.manifest.theme_color', '#123456');

        $app['config']->set('pwa.apps', [
            'site' => [
                'manifest' => ['name' => 'Site', 'short_name' => 'Site'],
            ],
            'checkin' => [
                'domain' => 'checkin.acme.test',
                'manifest' => ['name' => 'Check-in', 'short_name' => 'Check-in'],
                'assets' => ['path' => 'pwa/checkin'],
                'service_worker' => [
                    'navigation' => ['strategy' => 'app-shell', 'fallback' => 'app-shell'],
                    'precache' => ['vite_entries' => ['resources/js/checkin/app.tsx']],
                ],
                'install' => [
                    'root_view' => 'resources/views/checkin.blade.php',
                    'entry' => 'resources/js/checkin/app.tsx',
                ],
            ],
            'admin' => [
                'prefix' => '/admin',
                'manifest' => ['name' => 'Admin', 'short_name' => 'Admin'],
                'service_worker' => ['navigation' => ['fallback' => 'none']],
            ],
        ]);
    }
}
