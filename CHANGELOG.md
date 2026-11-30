# Changelog

## Unreleased

- `service_worker.precache.vite_entries` to precache only what some Vite
  entries reach.
- Requests made by pages on excluded paths are no longer cached.
- `pwa.install` config (and `--view`, `--entry`, `--js-path` options) for
  apps with a custom root view, entry point or helpers folder.
- `<InstallPrompt />` reads the dismissed state with `useSyncExternalStore`
  instead of setting state in an effect (`react-hooks/set-state-in-effect`).
- Initial version: dynamic manifest, Laravel-served service worker, `@pwaHead`,
  `pwa:install`, `pwa:icons`, `pwa:doctor` and React helpers for Inertia.
