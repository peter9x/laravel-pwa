<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | When disabled, @pwaHead renders nothing and the service worker route
    | serves a "kill switch" worker that unregisters itself and clears its
    | caches, so browsers that already installed the PWA are cleaned up.
    |
    */

    'enabled' => env('PWA_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Debug
    |--------------------------------------------------------------------------
    |
    | Logs service worker lifecycle and caching decisions to the console.
    |
    */

    'debug' => env('PWA_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Domain and Prefix
    |--------------------------------------------------------------------------
    |
    | "domain" restricts the PWA routes (manifest, service worker, offline
    | page) to one host, e.g. "app.example.com". Null: every domain.
    |
    | "prefix" serves the PWA from a sub-path, e.g. "/app": the routes become
    | /app/manifest.webmanifest, /app/sw.js... and the scope and start URL
    | default to "/app".
    |
    */

    'domain' => env('PWA_DOMAIN'),

    'prefix' => null,

    /*
    |--------------------------------------------------------------------------
    | Web App Manifest
    |--------------------------------------------------------------------------
    |
    | Served dynamically at the "routes.manifest" URL - there is no file to
    | regenerate. Null / empty values are left out of the manifest.
    |
    | "id", "start_url" and "scope" default to the prefix above (or "/").
    |
    | "icons" may stay empty: the icons found in the assets folder below
    | (created by "php artisan pwa:icons") are used automatically.
    |
    */

    'manifest' => [
        'name' => env('APP_NAME', 'Laravel'),
        'short_name' => env('PWA_SHORT_NAME', env('APP_NAME', 'Laravel')),
        'description' => null,
        'id' => null,
        'start_url' => null,
        'scope' => null,
        'display' => 'standalone',
        'orientation' => 'any',
        'theme_color' => '#4f46e5',
        'theme_color_dark' => null,
        'background_color' => '#ffffff',
        'lang' => null,
        'dir' => null,
        'categories' => [],
        'shortcuts' => [],
        'screenshots' => [],
        'icons' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Assets
    |--------------------------------------------------------------------------
    |
    | Every PWA image lives in one dedicated folder inside public/.
    |
    | "icon" is the default source image for "php artisan pwa:icons"
    | (relative to the project root, at least 512x512).
    |
    | "background_image" (relative to public/) is used as the background of
    | the generated iOS splash screens and of the offline page. When null,
    | the manifest background colour is used instead.
    |
    */

    'assets' => [
        'path' => 'pwa',
        'icon' => null,
        'background_image' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Service Worker
    |--------------------------------------------------------------------------
    |
    | "scope" defaults to the prefix (or "/") and "cache_prefix" to "pwa".
    |
    | "skip_waiting": "prompt" keeps a new version waiting until the user
    | accepts it (<UpdatePrompt />); "auto" activates it right away, which
    | reloads the open pages.
    |
    | "precache.vite" precaches every file listed in the Vite build manifest,
    | so the app shell keeps working offline. "precache.urls" adds extra URLs.
    |
    */

    'service_worker' => [
        'path' => '/sw.js',
        'scope' => null,
        'cache_prefix' => null,
        'skip_waiting' => 'prompt',

        'precache' => [
            'vite' => true,
            // Only precache what these Vite entries reach (e.g. an admin app
            // that shares the build with a public website). Empty: everything.
            'vite_entries' => [],
            'build_directory' => 'build',
            'urls' => [],
        ],

        /*
        | Page navigations.
        |
        | strategy   network-first  always try the network (Inertia, Blade)
        |            app-shell      answer with the cached "app_shell" without
        |                           waiting for the network (single-page apps)
        |            cache-first    answer with the cached copy of each page
        |
        | fallback   what a navigation that fails gets:
        |            offline-page   the page at "routes.offline"
        |            app-shell      the cached "app_shell"
        |            none           the browser error page
        |
        | "app_shell" (null: the manifest start_url) must answer 200 without
        | redirecting. It is cached when the worker installs and refreshed
        | whenever a navigation reaches the network.
        |
        | "allow" lists the paths ("*" wildcard) this applies to; any other
        | navigation is left to the browser.
        */

        'navigation' => [
            'strategy' => 'network-first',
            'fallback' => 'offline-page',
            'app_shell' => null,
            'allow' => ['/*'],
            // Pages kept by the "cache-first" strategy.
            'max_entries' => 50,
        ],

        /*
        | Every other GET request: the first rule that matches wins.
        |
        | "match" is a path pattern ("*" wildcard), a request destination
        | (image, font, style, script, audio, video...) or a list of both.
        |
        | "strategy": cache-first, stale-while-revalidate, network-first or
        | network-only. "max_entries" bounds the cache of the rule.
        |
        | Requests that match no rule are left to the browser.
        */

        'runtime' => [
            ['match' => '/build/*', 'strategy' => 'cache-first'],
            ['match' => ['image', 'font'], 'strategy' => 'stale-while-revalidate', 'max_entries' => 80],
        ],

        // Shorthand for "network-only" rules checked before "runtime": paths
        // the worker never touches. Requests made by an excluded page (its
        // images, scripts, styles...) go straight to the network as well.
        'exclude' => [
            '/api/*',
            '/broadcasting/*',
            '/horizon*',
            '/telescope*',
            '/pulse*',
            '/nova*',
            '/storage/*',
            '/up',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | The routes are intentionally registered without the "web" middleware
    | group: they must be public, cookie-less and never redirect. The paths
    | are relative to the prefix above.
    |
    | The offline route only exists when the navigation fallback is
    | "offline-page".
    |
    */

    'routes' => [
        'enabled' => true,
        'manifest' => '/manifest.webmanifest',
        'offline' => '/offline',
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Install Prompt
    |--------------------------------------------------------------------------
    |
    | Whether <InstallPrompt /> invites visitors to install the app when they
    | open it in the browser. Disable it to stay quiet and offer installation
    | from your own UI instead (the usePwaInstall() hook keeps working).
    |
    | "delay" is the number of seconds to wait before showing the prompt and
    | "remind_after_days" how long it stays hidden after being dismissed
    | (0: it shows again the next time the app is opened).
    |
    */

    'install_prompt' => [
        'enabled' => env('PWA_INSTALL_PROMPT', true),
        'delay' => 0,
        'remind_after_days' => 14,
    ],

    /*
    |--------------------------------------------------------------------------
    | Installation Paths
    |--------------------------------------------------------------------------
    |
    | Files that "pwa:install" edits and "pwa:doctor" checks, relative to the
    | project root. Change them when the app does not use the default
    | Inertia layout (e.g. a separate admin app with its own root view).
    |
    | "entry" null looks for resources/js/app.{tsx,jsx,ts,js}.
    |
    | "js_path" is only used when you publish your own copy of the frontend
    | helpers ("pwa:install --publish") instead of importing "@laravel-pwa".
    |
    */

    'install' => [
        'root_view' => 'resources/views/app.blade.php',
        'entry' => null,
        'js_path' => 'resources/js/pwa',
    ],

    /*
    |--------------------------------------------------------------------------
    | Offline Page
    |--------------------------------------------------------------------------
    |
    | Texts of the page shown when a navigation fails without a connection.
    | Publish the view (tag "pwa-views") to fully customise it.
    |
    */

    'offline' => [
        'title' => 'You are offline',
        'message' => 'Check your internet connection and try again.',
        'retry' => 'Try again',
    ],

    /*
    |--------------------------------------------------------------------------
    | Apps
    |--------------------------------------------------------------------------
    |
    | Several PWAs in one application, each with its own domain or prefix,
    | manifest, service worker and assets. Every option above (except
    | "enabled" and "debug") can be set per app; what an app leaves out is
    | inherited from the values above.
    |
    | Routes are named "pwa.{app}.manifest", "pwa.{app}.sw"... and the head
    | tags are rendered with @pwaHead('checkin'). "default" is the app used by
    | @pwaHead and the commands when none is given (null: the first one).
    |
    | 'apps' => [
    |     'checkin' => [
    |         'domain' => env('CHECKIN_APP_DOMAIN'),
    |         'manifest' => ['name' => 'Check-in'],
    |         'assets' => ['path' => 'pwa/checkin'],
    |         'service_worker' => [
    |             'navigation' => ['strategy' => 'app-shell', 'fallback' => 'app-shell'],
    |         ],
    |     ],
    | ],
    |
    */

    'default' => null,

    'apps' => [],

];
