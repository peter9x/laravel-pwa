# Upgrade guide

## From 0.1 to 0.2

0.2 keeps working with a `config/pwa.php` published by 0.1 and with the
frontend helpers 0.1 copied to `resources/js/pwa`: after `composer update`
nothing has to change. The steps below are what it takes to use what is new.

```bash
composer require peter9x/laravel-pwa:^0.2
php artisan pwa:doctor
```

`pwa:doctor` lists the options your config file is missing, the ones that are
no longer used, and tells you when your copy of the helpers is outdated.

### What changes without touching anything

| | 0.1 | 0.2 |
| --- | --- | --- |
| Runtime caches | one `pwa-runtime` cache | one per rule: `pwa-runtime-build`, `pwa-runtime-image-font`. The old cache is deleted when the new worker activates. |
| Vite build files cached at runtime | bounded by `runtime_max_entries` | not bounded (file names are content-hashed and the precache is versioned) |
| `<meta name="pwa-sw">` | `content`, `data-scope` | also `data-app` and `data-protocol` |
| `vendor:publish` tag of the helpers | `pwa-react` | `pwa-js` (`pwa-react` still works) |
| Container | `Assets` was a singleton | `Assets`, `ManifestBuilder`, `ServiceWorkerBuilder` and `PrecacheResolver` describe the default app and are built per app (`Pwa::app('name')->assets()`...) |

Every user gets a new service worker version on the first deploy, as with any
configuration change.

### 1. Config file

Your published file keeps working: the package defaults are now merged
recursively under it, so the new options (`service_worker.navigation`,
`service_worker.runtime`, `service_worker.skip_waiting`, `domain`, `prefix`,
`apps`...) have their default value. Copy the ones you want to change from
[config/pwa.php](config/pwa.php), or republish the file:

```bash
php artisan vendor:publish --tag=pwa-config --force
```

- **`service_worker.runtime_max_entries`** is no longer used. Set
  `max_entries` on the rule instead:

  ```php
  'runtime' => [
      ['match' => '/build/*', 'strategy' => 'cache-first'],
      ['match' => ['image', 'font'], 'strategy' => 'stale-while-revalidate', 'max_entries' => 80],
  ],
  ```

- **`manifest.id`, `manifest.start_url`, `manifest.scope` and
  `service_worker.scope`** can now be `null`: they default to `prefix`, or
  `/`. The `'/'` values of a 0.1 file are still honoured.

- **`service_worker.cache_prefix`** can now be `null` (`pwa`). Keep the value
  you have.

### 2. Frontend helpers

0.1 copied the helpers to `resources/js/pwa`, where they stopped following the
package. They keep working with the 0.2 service worker, and `pwa:doctor` now
warns that they are outdated. Pick one:

**Import them from the package (recommended).** Delete your copy and let
`pwa:install` add the `@laravel-pwa` alias:

```bash
rm -r resources/js/pwa
php artisan pwa:install
```

then replace the imports:

```diff
-import { InstallPrompt, OfflineIndicator, registerPwa, UpdatePrompt } from './pwa';
+import { InstallPrompt, OfflineIndicator, registerPwa, UpdatePrompt } from '@laravel-pwa';
```

If you changed the components, move those changes to props first (`className`,
`installClassName`, the texts), or keep a copy.

**Keep a copy.** Update it and keep importing it with a relative path:

```bash
php artisan pwa:install --publish --force
```

### 3. Inertia

`registerPwa()` no longer imports Inertia. The handling of visits that fail
offline moved to an optional module - without it, such a visit throws again
instead of keeping the current page. Add it next to `registerPwa()`:

```diff
 import { registerPwa } from '@laravel-pwa';
+import { registerInertiaOffline } from '@laravel-pwa/inertia';

 registerPwa();
+registerInertiaOffline();
```

`pwa:install` adds both lines on a new installation, when the project depends
on `@inertiajs/react`; it does not touch an entry point that already calls
`registerPwa()`.

### 4. Several PWAs, domains and prefixes (optional)

If you worked around the single global configuration - your own routes for a
second manifest or service worker, a domain check in a middleware, a copy of
`register.ts` - describe the case in the configuration instead:

```php
'apps' => [
    'checkin' => [
        'domain' => env('CHECKIN_APP_DOMAIN'),
        'manifest' => ['name' => 'Check-in'],
        'assets' => ['path' => 'pwa/checkin'],
        'service_worker' => [
            // The caches this PWA already has in the browsers of its users.
            'cache_prefix' => 'pwa',
            'navigation' => ['strategy' => 'app-shell', 'fallback' => 'app-shell'],
            'precache' => ['vite_entries' => ['resources/js/checkin_app/main.tsx']],
        ],
    ],
],
```

Things to know when you add `apps`:

- The top level of the file becomes the defaults every app inherits.
- Routes are renamed from `pwa.manifest`, `pwa.sw` and `pwa.offline` to
  `pwa.{app}.manifest`, `pwa.{app}.sw` and `pwa.{app}.offline`.
- An app with a `domain` answers 404 on every other host.
- The `offline` route is only registered when `navigation.fallback` is
  `offline-page`.
- The cache prefix of an app defaults to `pwa.{app}`. Set `cache_prefix`
  explicitly, as above, to let the new worker clean up the caches of the one
  it replaces; otherwise they stay in the browser until the user clears them.
- An app with a `prefix` ignores inherited `start_url`, `scope` and `id`
  values and uses the prefix, unless it sets its own.
- Use `@pwaHead('checkin')` in the view of each app, and `--app=checkin` with
  `pwa:install`, `pwa:icons` and `pwa:doctor`.
