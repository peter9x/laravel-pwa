/*
 * Service worker of peter9x/laravel-pwa.
 *
 * Served by Laravel: the configuration below (self.__PWA_CONFIG__) is injected
 * on every request and its "version" changes with each build / config change.
 *
 * Strategies
 *   - navigations ............ network first, offline page as fallback
 *   - Inertia (X-Inertia) .... network only, never cached
 *   - Vite build assets ...... cache first (file names are content-hashed)
 *   - images & fonts ......... stale-while-revalidate (bounded)
 *   - everything else ........ untouched (default browser behaviour)
 */

const PWA = self.__PWA_CONFIG__;

const PRECACHE = `${PWA.cachePrefix}-precache-${PWA.version}`;
const RUNTIME = `${PWA.cachePrefix}-runtime`;

const log = (...args) => PWA.debug && console.log('[pwa]', ...args);

const excluded = PWA.exclude.map(
    (pattern) => new RegExp('^' + pattern.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$'),
);

const isExcluded = (pathname) => excluded.some((regex) => regex.test(pathname));

/* ------------------------------------------------------------------ install */

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(PRECACHE);

            // The offline page is mandatory: fail the install if it cannot be cached.
            await cache.add(new Request(PWA.offlineUrl, { cache: 'reload' }));

            // Everything else is best effort, a missing file must not block the worker.
            const results = await Promise.allSettled(
                PWA.precache.map((url) => cache.add(new Request(url, { cache: 'reload' }))),
            );

            const failed = results.filter((result) => result.status === 'rejected').length;
            log(`precached ${results.length - failed}/${results.length} files (version ${PWA.version})`);

            // No skipWaiting() here: the page decides when to activate a new
            // version (see the SKIP_WAITING message), so users are never
            // switched to new assets in the middle of a session.
        })(),
    );
});

/* ----------------------------------------------------------------- activate */

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keys = await caches.keys();

            await Promise.all(
                keys
                    .filter((key) => key.startsWith(`${PWA.cachePrefix}-`) && key !== PRECACHE && key !== RUNTIME)
                    .map((key) => caches.delete(key)),
            );

            if (self.registration.navigationPreload) {
                await self.registration.navigationPreload.enable();
            }

            await self.clients.claim();
            log(`active (version ${PWA.version})`);
        })(),
    );
});

/* ------------------------------------------------------------------ message */

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

/* -------------------------------------------------------------------- fetch */

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET' || request.headers.has('range')) {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin || isExcluded(url.pathname)) {
        return;
    }

    // Inertia visits return JSON for the same URL as the HTML page: always
    // let them reach the server (asset versioning, 409 responses, auth...).
    if (request.headers.has('X-Inertia')) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(handleNavigation(event));

        return;
    }

    if (url.pathname.startsWith(PWA.buildPath)) {
        event.respondWith(unlessFromExcludedPage(event, () => cacheFirst(request)));

        return;
    }

    if (request.destination === 'image' || request.destination === 'font') {
        event.respondWith(unlessFromExcludedPage(event, () => staleWhileRevalidate(event)));
    }
});

// Pages on excluded paths are still inside the scope, so their requests reach
// the worker: send them straight to the network, without caching anything.
async function unlessFromExcludedPage(event, strategy) {
    const client = event.clientId ? await self.clients.get(event.clientId) : null;

    if (client && isExcluded(new URL(client.url).pathname)) {
        return fetch(event.request);
    }

    return strategy();
}

async function handleNavigation(event) {
    try {
        const preloaded = await event.preloadResponse;

        if (preloaded) {
            return preloaded;
        }

        return await fetch(event.request);
    } catch (error) {
        log('navigation failed, serving the offline page', event.request.url);

        const offline = await caches.match(PWA.offlineUrl, { cacheName: PRECACHE });

        return offline || Response.error();
    }
}

async function cacheFirst(request) {
    const cached = await caches.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        const cache = await caches.open(RUNTIME);
        await cache.put(request, response.clone());
        trim(cache);
    }

    return response;
}

async function staleWhileRevalidate(event) {
    const cache = await caches.open(RUNTIME);
    const cached = await caches.match(event.request);

    const refresh = fetch(event.request)
        .then(async (response) => {
            if (response.ok) {
                await cache.put(event.request, response.clone());
                trim(cache);
            }

            return response;
        })
        .catch(() => undefined);

    if (cached) {
        event.waitUntil(refresh);

        return cached;
    }

    return (await refresh) || Response.error();
}

async function trim(cache) {
    const keys = await cache.keys();
    const overflow = keys.length - PWA.runtimeMaxEntries;

    for (let index = 0; index < overflow; index++) {
        await cache.delete(keys[index]);
    }
}
