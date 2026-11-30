# Laravel PWA for Inertia + React

[![tests](https://github.com/peter9x/laravel-pwa/actions/workflows/tests.yml/badge.svg)](https://github.com/peter9x/laravel-pwa/actions/workflows/tests.yml)

Turn a Laravel + Inertia + React application into an installable, offline-aware
Progressive Web App, following current PWA best practices - without Workbox,
extra npm dependencies or build steps.

- **Dynamic manifest** served from `config/pwa.php` (nothing to regenerate).
- **Service worker served by Laravel**, versioned automatically on every deploy,
  that precaches your Vite build and never interferes with Inertia requests.
- **React hooks and components** (TypeScript) published into your project:
  install prompt (with iOS instructions), update prompt and offline indicator.
- **Icon generator**: icons, maskable icons, Apple touch icon and iOS splash
  screens from a single image, all in one dedicated folder (`public/pwa`).
- **`pwa:doctor`** to check installability requirements.
- CSP friendly: no inline scripts.

## Requirements

- PHP 8.2+ and Laravel 12 or 13
- Inertia 2 with React 18 or 19 (TypeScript or JavaScript with Vite)
- The GD extension, only for `pwa:icons`
- HTTPS in production (service workers also work on `localhost`)

## Installation

```bash
composer require peter9x/laravel-pwa
php artisan pwa:install
```

`pwa:install`:

1. publishes `config/pwa.php`;
2. copies the React helpers to `resources/js/pwa`;
3. copies a default icon set to `public/pwa`;
4. adds `@pwaHead` to `resources/views/app.blade.php`;
5. imports and calls `registerPwa()` in `resources/js/app.tsx`.

Use `--no-patch` to skip steps 4 and 5 and do them by hand, and `--force` to
overwrite files that already exist.

### Custom paths

When your app does not use the default Inertia layout (for example, a separate
admin app with its own root view and entry point), point the commands at your
files with `pwa.install` in `config/pwa.php`:

```php
'install' => [
    'root_view' => 'resources/views/admin/app.blade.php',
    'entry' => 'resources/js/admin/app.tsx',
    'js_path' => 'resources/js/admin/pwa',
],
```

or with options, which take precedence over the config:

```bash
php artisan pwa:install --view=resources/views/admin/app.blade.php \
    --entry=resources/js/admin/app.tsx --js-path=resources/js/admin/pwa
```

`pwa:doctor` accepts the same options and reads the same config. The import of
`registerPwa()` is written relative to the entry point (`./pwa`, `../pwa`...).

Then render the components once, for the whole app, in `resources/js/app.tsx`:

```tsx
import { InstallPrompt, OfflineIndicator, registerPwa, UpdatePrompt } from './pwa';

createInertiaApp({
    // ...
    setup({ el, App, props }) {
        createRoot(el).render(
            <>
                <App {...props} />
                <InstallPrompt />
                <UpdatePrompt />
                <OfflineIndicator />
            </>,
        );
    },
});

registerPwa();
```

Finally, generate your own icons and check the setup:

```bash
php artisan pwa:icons resources/images/icon.png
php artisan pwa:doctor
```

> The service worker is only registered in production builds (`npm run build`).
> Pass `registerPwa({ enabledInDev: true })` to try it with the Vite dev server.

## Icons, splash screens and background image

Everything lives in a single folder, `public/pwa` (configurable with
`pwa.assets.path`).

```bash
php artisan pwa:icons resources/images/icon.png \
    --background="#0f172a" \
    --background-image=resources/images/splash-background.jpg
```

| File | Purpose |
| --- | --- |
| `icon-192.png`, `icon-512.png` | Manifest icons (`purpose: any`) |
| `icon-maskable-192.png`, `icon-maskable-512.png` | Maskable icons, padded to the safe zone on the background colour |
| `apple-touch-icon.png` | iOS home screen icon (180x180, opaque) |
| `favicon-32.png` | Optional favicon |
| `splash-*.png` | iOS / iPadOS launch screens, linked automatically by `@pwaHead` |

Options:

- `source` - at least 512x512 (1024x1024 recommended). Defaults to `pwa.assets.icon`.
- `--background` - defaults to `pwa.manifest.background_color`.
- `--background-image` - fills the splash screens (cropped to cover), with the
  icon centred on top. Defaults to `pwa.assets.background_image`.
- `--padding` - padding of maskable icons (default `0.1`). Use `0` when your
  source image already includes its own safe area.
- `--no-splash` - skip the splash screens.

`pwa.assets.background_image` (a path inside `public/`, e.g.
`pwa/background.jpg`) is also used as the background of the offline page.

To use icons that live somewhere else, declare them in `pwa.manifest.icons`.

## Configuration

`config/pwa.php` is documented inline. The most relevant options:

| Option | Description |
| --- | --- |
| `enabled` | `PWA_ENABLED`. When `false`, a kill-switch worker unregisters the PWA from browsers that installed it. |
| `manifest.*` | Any web app manifest member: name, colours, `display`, `shortcuts`, `screenshots`... |
| `manifest.theme_color_dark` | Optional theme colour for dark mode. |
| `service_worker.precache.vite` | Precache every file of the Vite build (default `true`). |
| `service_worker.precache.vite_entries` | Only precache what these Vite entries reach (patterns, `*` wildcard), e.g. an admin app sharing the build with a public site. Empty: the whole build. |
| `service_worker.precache.urls` | Extra URLs to precache. |
| `service_worker.exclude` | Paths the worker never handles (`/api/*`, `/horizon*`...). Requests made by an excluded page go straight to the network too. |
| `install_prompt.enabled` | `PWA_INSTALL_PROMPT`. Show `<InstallPrompt />` when the app is opened in the browser (default `true`). |
| `install_prompt.delay` | Seconds to wait before showing the prompt (default `0`). |
| `install_prompt.remind_after_days` | Days the prompt stays hidden after being dismissed (default `14`); `0` shows it again the next time the app is opened. |
| `routes.*` | URLs of the manifest and of the offline page. |
| `offline.*` | Texts of the offline page. |

To customise the offline page markup:

```bash
php artisan vendor:publish --tag=pwa-views
```

## React API

All of it lives in `resources/js/pwa` - it is your code, change it freely.

```tsx
import { usePwaInstall, usePwaUpdate, useOnlineStatus } from '@/pwa';

function InstallButton() {
    const { canInstall, needsManualInstall, isInstalled, install } = usePwaInstall();

    if (canInstall) {
        return <button onClick={() => install()}>Install</button>;
    }

    // iOS has no install prompt: explain "Share → Add to Home Screen".
    return needsManualInstall ? <IosInstructions /> : null;
}

function Status() {
    const { updateAvailable, update } = usePwaUpdate();
    const { isOffline } = useOnlineStatus();
    // ...
}
```

| Export | Description |
| --- | --- |
| `registerPwa(options?)` | Starts everything. Options: `enabledInDev`, `updateInterval`. |
| `usePwaInstall()` | `canInstall`, `isInstalled`, `isIos`, `needsManualInstall`, `install()`. |
| `usePwaUpdate()` | `updateAvailable`, `update()`, `checkForUpdate()`. |
| `useOnlineStatus()` | `isOnline`, `isOffline`, `lastFailedVisit`. |
| `<InstallPrompt />` | Install dialog shown on page open; remembers when it was dismissed. |
| `<UpdatePrompt />` | "A new version is available" banner. |
| `<OfflineIndicator />` | Banner shown while offline. |

Components are styled with Tailwind classes and accept their texts as props,
so they are easy to translate:

```tsx
<InstallPrompt
    title="Instalar a app"
    description="Fica no ecrã principal, em ecrã inteiro e disponível sem rede."
    installLabel="Instalar"
    dismissLabel="Agora não"
    iosSteps={['Toque em Partilhar na barra do browser.', 'Escolha "Adicionar ao ecrã principal".']}
    installClassName="bg-brand text-brand-dark"
/>
```

### Install prompt on page open

By default `<InstallPrompt />` invites visitors to install the app as soon as
they open it in the browser. Turn that off in `config/pwa.php` (or with
`PWA_INSTALL_PROMPT=false`) and offer installation from your own UI instead,
with `usePwaInstall()`:

```php
'install_prompt' => [
    'enabled' => env('PWA_INSTALL_PROMPT', true),
    'delay' => 0,              // seconds before it shows
    'remind_after_days' => 14, // after "Not now"
],
```

The `enabled`, `delay`, `remindAfterDays` and `icon` props override the
configuration for a single `<InstallPrompt />`. Use `installClassName` to give
the install button your brand colours and `iosSteps` to translate the two
"Add to Home Screen" steps shown on iOS.

The hooks are safe to use with Inertia SSR.

## How the service worker behaves

| Request | Strategy |
| --- | --- |
| Page navigations | Network first; the offline page when there is no connection |
| Inertia visits (`X-Inertia`) | Network only, never cached |
| Vite build assets (`/build/*`) | Precached on install, cache first |
| Images and fonts | Stale-while-revalidate, bounded |
| `POST`/`PUT`/..., other origins, excluded paths | Not handled |

- **Versioning** - the cache version is a hash of the Vite manifest, the PWA
  configuration and the worker itself. Deploying a new build is all it takes
  for browsers to pick up the update.
- **Updates** - a new worker waits until the user accepts the update in
  `<UpdatePrompt />` (or `update()`), then the page reloads. Users are never
  switched to new assets in the middle of a session.
- **Offline Inertia visits** - a visit that fails without a connection keeps
  the current page on screen and `<OfflineIndicator />` explains why.
- HTML pages are not cached on purpose: Inertia pages embed user data.

## Blade and PHP

```blade
<head>
    ...
    @pwaHead
</head>
```

```php
use Peter9x\LaravelPwa\Facades\Pwa;

Pwa::manifest();   // the manifest as an array
Pwa::version();    // current service worker / cache version
Pwa::head();       // what @pwaHead renders
```

## Deployment notes

- Run `npm run build` before serving: the precache list comes from
  `public/build/manifest.json`.
- `/sw.js`, `/manifest.webmanifest` and `/offline` are Laravel routes. If your
  web server answers `*.js` requests itself (some nginx configs do), let these
  reach Laravel, e.g. `location = /sw.js { try_files $uri /index.php?$query_string; }`.
- The routes are public and cookie-less by design; do not put them behind auth.
- The app is expected to be served from the root of its domain.

## Testing

```bash
composer test   # Pest
composer lint   # Pint
npm run types   # type-check the React helpers
```

## License

MIT - see [LICENSE](LICENSE).
