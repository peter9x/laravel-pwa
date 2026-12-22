# Changelog

## 0.3.1 - 2026-12-22

- Fixed "Update" doing nothing, with `<UpdatePrompt />` left open, in a tab
  opened before the first service worker was installed: the new version was
  activated but the page did not reload.

## 0.3.0 - 2026-12-22

- **Push notifications**: the service worker shows the messages the application
  sends, in the declarative web push format or as a plain
  `{ title, body, navigate }`, and opens their page when they are tapped.
  `usePwaPush()` (and `subscribeToPush()`, `unsubscribeFromPush()`,
  `getPushSubscription()`, `isPushSupported()`) subscribe the device. Sending
  is up to the application, e.g. with `laravel-notification-channels/webpush`.

## 0.2.0 - 2026-11-30

See [UPGRADE.md](UPGRADE.md). A config file and frontend helpers published by
0.1 keep working.

- **Several PWAs per application** with `apps`: each has its own `domain` or
  `prefix`, manifest, service worker, caches and assets, and inherits the rest
  from the top level of the config. Routes are bound to the domain / prefix
  and named `pwa.{app}.*`; `@pwaHead('app')`, `Pwa::app('app')` and `--app` on
  `pwa:install`, `pwa:icons` and `pwa:doctor`. `domain` and `prefix` also work
  without `apps`.
- **Configurable navigation** (`service_worker.navigation`): `network-first`,
  `app-shell` or `cache-first`, with an `offline-page`, `app-shell` or `none`
  fallback and an `allow` list. The app shell is precached and refreshed
  whenever a navigation reaches the network. The offline route is only
  registered for the `offline-page` fallback.
- **Runtime caching rules** (`service_worker.runtime`): `match` a path pattern
  or a request destination with `cache-first`, `stale-while-revalidate`,
  `network-first` or `network-only`, and bound each cache with `max_entries`.
  `exclude` is shorthand for `network-only`. Replaces `runtime_max_entries`.
- `service_worker.skip_waiting`: `prompt` (default) or `auto`.
- **Frontend helpers imported from the package** through the `@laravel-pwa`
  alias, which `pwa:install` adds to the Vite, TypeScript and Tailwind
  configuration, instead of being copied into the project
  (`pwa:install --publish` still copies them).
- `registerPwa()` no longer depends on Inertia; the offline handling of
  Inertia visits moved to `registerInertiaOffline()` in `@laravel-pwa/inertia`,
  added by `pwa:install` when the project uses `@inertiajs/react`.
  `registerPwa({ app })` reads the head tags of one app.
- Versioned messages between the page and the service worker
  (`{ type, protocol }`); the worker ignores protocols it does not know.
- The package defaults are merged recursively under the published config:
  new nested options get a default without republishing the file.
- `pwa:doctor` requests the manifest, service worker and offline page on the
  domain of each app and checks they do not answer elsewhere, that the app
  shell answers 200 without redirecting, that the scope covers the start URL,
  that the strategies are valid, and reports missing, unknown and deprecated
  config options and outdated published helpers.
- Runtime caches are split per rule and the worker only cleans up the caches
  of its own app.
- Service worker tests (Vitest) against in-memory `caches` / `fetch`.

## 0.1.0 - 2026-11-30

- `install_prompt` config (`enabled`, `delay`, `remind_after_days`) to choose
  whether `<InstallPrompt />` shows when the app is opened in the browser;
  the prompt is now a dialog with the app icon.
- `service_worker.precache.vite_entries` to precache only what some Vite
  entries reach.
- Requests made by pages on excluded paths are no longer cached.
- `pwa.install` config (and `--view`, `--entry`, `--js-path` options) for
  apps with a custom root view, entry point or helpers folder.
- `<InstallPrompt />` reads the dismissed state with `useSyncExternalStore`
  instead of setting state in an effect (`react-hooks/set-state-in-effect`).
- Initial version: dynamic manifest, Laravel-served service worker, `@pwaHead`,
  `pwa:install`, `pwa:icons`, `pwa:doctor` and React helpers for Inertia.
