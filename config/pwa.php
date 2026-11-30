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
    | Web App Manifest
    |--------------------------------------------------------------------------
    |
    | Served dynamically at the "routes.manifest" URL - there is no file to
    | regenerate. Null / empty values are left out of the manifest.
    |
    | "icons" may stay empty: the icons found in the assets folder below
    | (created by "php artisan pwa:icons") are used automatically.
    |
    */

    'manifest' => [
        'name' => env('APP_NAME', 'Laravel'),
        'short_name' => env('PWA_SHORT_NAME', env('APP_NAME', 'Laravel')),
        'description' => null,
        'id' => '/',
        'start_url' => '/',
        'scope' => '/',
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
    | "precache.vite" precaches every file listed in the Vite build manifest,
    | so the app shell keeps working offline. "precache.urls" adds extra URLs.
    |
    | "exclude" lists path patterns ("*" wildcard) the worker never touches.
    | Requests made by an excluded page (its images, scripts, styles...) go
    | straight to the network as well, without being cached.
    |
    */

    'service_worker' => [
        'path' => '/sw.js',
        'scope' => '/',
        'cache_prefix' => 'pwa',

        'precache' => [
            'vite' => true,
            // Only precache what these Vite entries reach (e.g. an admin app
            // that shares the build with a public website). Empty: everything.
            'vite_entries' => [],
            'build_directory' => 'build',
            'urls' => [],
        ],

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

        // Maximum number of images / fonts kept in the runtime cache.
        'runtime_max_entries' => 80,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | The routes are intentionally registered without the "web" middleware
    | group: they must be public, cookie-less and never redirect.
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

];
