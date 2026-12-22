/*
 * Service worker of peter9x/laravel-pwa.
 *
 * Served by Laravel: the configuration below (self.__PWA_CONFIG__) is injected
 * on every request and its "version" changes with each build / config change.
 *
 * Everything it does comes from config/pwa.php ("service_worker"):
 *   - navigations ............ "navigation": network-first, app-shell or
 *                              cache-first, with a fallback when they fail
 *   - Inertia (X-Inertia) .... network only, never cached
 *   - other GET requests ..... first matching "runtime" rule (cache-first,
 *                              stale-while-revalidate, network-first, network-only)
 *   - everything else ........ untouched (default browser behaviour)
 *
 * It also shows the push notifications the application sends and opens their
 * page when they are tapped.
 */

const PWA = self.__PWA_CONFIG__;

// Message protocols this worker understands. Messages without a "protocol"
// come from the 0.1 client (protocol 1).
const PROTOCOLS = [1, 2];

const PRECACHE = `${PWA.cachePrefix}-precache-${PWA.version}`;
const RUNTIME = `${PWA.cachePrefix}-runtime`;
const PAGES = `${RUNTIME}-pages`;

const NAVIGATION = PWA.navigation;

const log = (...args) => PWA.debug && console.log('[pwa]', ...args);

const matcher = (patterns) => {
    const expressions = patterns.map(
        (pattern) => new RegExp('^' + pattern.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$'),
    );

    return (pathname) => expressions.some((regex) => regex.test(pathname));
};

const isExcluded = matcher(PWA.exclude);
const isAllowedNavigation = matcher(NAVIGATION.allow);

const rules = PWA.rules.map((rule) => ({
    ...rule,
    cacheName: `${RUNTIME}-${rule.cache}`,
    matchesPath: matcher(rule.paths),
}));

const findRule = (request, url) =>
    rules.find((rule) => rule.matchesPath(url.pathname) || rule.destinations.includes(request.destination));

/* ------------------------------------------------------------------ install */

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(PRECACHE);

            // The navigation fallbacks are mandatory: fail the install if they cannot be cached.
            if (PWA.offlineUrl) {
                await cache.add(new Request(PWA.offlineUrl, { cache: 'reload' }));
            }

            if (NAVIGATION.appShell) {
                const shell = await fetch(new Request(NAVIGATION.appShell, { cache: 'reload', credentials: 'same-origin' }));

                if (!isCacheablePage(shell)) {
                    throw new Error(`[pwa] the app shell ${NAVIGATION.appShell} must answer 200 without redirecting`);
                }

                await cache.put(NAVIGATION.appShell, shell);
            }

            // Everything else is best effort, a missing file must not block the worker.
            const results = await Promise.allSettled(
                PWA.precache.map((url) => cache.add(new Request(url, { cache: 'reload' }))),
            );

            const failed = results.filter((result) => result.status === 'rejected').length;
            log(`precached ${results.length - failed}/${results.length} files (version ${PWA.version})`);

            // With "prompt" the page decides when to activate a new version
            // (see the SKIP_WAITING message), so users are never switched to
            // new assets in the middle of a session.
            if (PWA.skipWaiting === 'auto') {
                await self.skipWaiting();
            }
        })(),
    );
});

/* ----------------------------------------------------------------- activate */

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keep = new Set([PRECACHE, PAGES, ...rules.map((rule) => rule.cacheName)]);
            const keys = await caches.keys();

            // Only caches of this app: another app on the same origin has its own prefix.
            const mine = (key) => key.startsWith(`${PWA.cachePrefix}-precache-`) || key === RUNTIME || key.startsWith(`${RUNTIME}-`);

            await Promise.all(keys.filter((key) => mine(key) && !keep.has(key)).map((key) => caches.delete(key)));

            if (self.registration.navigationPreload) {
                // Only network-first navigations use the preloaded response.
                if (NAVIGATION.strategy === 'network-first') {
                    await self.registration.navigationPreload.enable();
                } else {
                    await self.registration.navigationPreload.disable();
                }
            }

            await self.clients.claim();
            log(`active (version ${PWA.version})`);
        })(),
    );
});

/* ------------------------------------------------------------------ message */

self.addEventListener('message', (event) => {
    const data = event.data;

    if (!data || typeof data.type !== 'string') {
        return;
    }

    if (!PROTOCOLS.includes(data.protocol === undefined ? 1 : data.protocol)) {
        log(`ignored "${data.type}": unknown protocol ${data.protocol}`);

        return;
    }

    if (data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

/* --------------------------------------------------------------------- push */

self.addEventListener('push', (event) => {
    // Declarative web push (Safari 18.4+): the browser already has the
    // notification and shows it, with its page, when the worker does not.
    if (event.notification || !event.data) {
        return;
    }

    event.waitUntil(showNotification(event.data));
});

self.addEventListener('notificationclick', (event) => {
    const { navigate, actions = {} } = event.notification.data || {};
    const url = (event.action && actions[event.action]) || navigate;

    event.notification.close();

    if (url) {
        event.waitUntil(openPage(url));
    }
});

/**
 * Accepts the declarative format ({ web_push: 8030, notification: { title, navigate, ... } })
 * and a plain { title, body, navigate, ... }.
 */
function showNotification(data) {
    let message;

    try {
        message = data.json();
    } catch (error) {
        message = { title: data.text() };
    }

    const { title, navigate, actions, data: custom, ...options } = (message && message.notification) || message || {};
    const list = Array.isArray(actions) ? actions : [];

    // A push must always show something: browsers revoke the subscription otherwise.
    return self.registration.showNotification(title || self.location.host, {
        ...options,
        actions: list.map(({ action, title: label, icon }) => ({ action, title: label, icon })),
        data: {
            navigate: navigate || null,
            actions: Object.fromEntries(list.filter((item) => item.navigate).map((item) => [item.action, item.navigate])),
            data: custom === undefined ? null : custom,
        },
    });
}

/**
 * Focus the window that is already on the page, or open it. Other windows are
 * left alone: they may have a form being filled in.
 */
async function openPage(target) {
    const url = new URL(target, self.location.origin);

    if (!['http:', 'https:'].includes(url.protocol)) {
        return;
    }

    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const open = windows.find((client) => client.url === url.href);

    await (open ? open.focus() : self.clients.openWindow(url.href));
}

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
        const untouched = NAVIGATION.strategy === 'network-first' && NAVIGATION.fallback === 'none';

        if (!untouched && isAllowedNavigation(url.pathname)) {
            event.respondWith(handleNavigation(event));
        }

        return;
    }

    const rule = findRule(request, url);

    if (rule && rule.strategy !== 'network-only') {
        event.respondWith(unlessFromExcludedPage(event, () => strategies[rule.strategy](event, rule)));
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

/* --------------------------------------------------------------- navigation */

// A page that can be stored and served again to a navigation: a redirected
// response cannot, browsers refuse it.
const isCacheablePage = (response) => response.ok && !response.redirected;

async function handleNavigation(event) {
    const { request } = event;

    if (NAVIGATION.strategy === 'app-shell') {
        const shell = await cachedAppShell();

        if (shell) {
            event.waitUntil(refreshAppShell());

            return shell;
        }
    }

    if (NAVIGATION.strategy === 'cache-first') {
        const cached = await caches.match(request, { cacheName: PAGES });

        if (cached) {
            return cached;
        }
    }

    try {
        const response = (await event.preloadResponse) || (await fetch(request));

        if (NAVIGATION.strategy === 'cache-first' && isCacheablePage(response)) {
            const copy = response.clone();

            event.waitUntil(
                caches.open(PAGES).then(async (cache) => {
                    await cache.put(request, copy);
                    await trim(cache, NAVIGATION.maxEntries);
                }),
            );
        }

        if (NAVIGATION.appShell) {
            // The network is reachable: keep the cached shell up to date.
            const isShell = new URL(request.url).pathname + new URL(request.url).search === NAVIGATION.appShell;

            event.waitUntil(refreshAppShell(isShell ? response.clone() : undefined));
        }

        return response;
    } catch (error) {
        log('navigation failed, serving the fallback', request.url);

        return navigationFallback();
    }
}

function cachedAppShell() {
    return caches.match(NAVIGATION.appShell, { cacheName: PRECACHE });
}

async function navigationFallback() {
    const url = { 'offline-page': PWA.offlineUrl, 'app-shell': NAVIGATION.appShell }[NAVIGATION.fallback];
    const cached = url ? await caches.match(url, { cacheName: PRECACHE }) : undefined;

    return cached || Response.error();
}

async function refreshAppShell(response) {
    try {
        const shell = response || (await fetch(new Request(NAVIGATION.appShell, { cache: 'no-cache', credentials: 'same-origin' })));

        // A redirect (e.g. to a login page) or an error must never replace a good shell.
        if (isCacheablePage(shell)) {
            const cache = await caches.open(PRECACHE);
            await cache.put(NAVIGATION.appShell, shell);
        }
    } catch (error) {
        // Offline: keep the shell we have.
    }
}

/* --------------------------------------------------------------- strategies */

const strategies = {
    'cache-first': cacheFirst,
    'stale-while-revalidate': staleWhileRevalidate,
    'network-first': networkFirst,
};

async function store(rule, request, response) {
    if (!response.ok) {
        return;
    }

    const cache = await caches.open(rule.cacheName);
    await cache.put(request, response);
    await trim(cache, rule.maxEntries);
}

async function cacheFirst(event, rule) {
    // Any cache: precached files are served from the precache.
    const cached = await caches.match(event.request);

    if (cached) {
        return cached;
    }

    const response = await fetch(event.request);
    event.waitUntil(store(rule, event.request, response.clone()));

    return response;
}

async function staleWhileRevalidate(event, rule) {
    const cached = await caches.match(event.request);

    const refresh = fetch(event.request)
        .then((response) => {
            event.waitUntil(store(rule, event.request, response.clone()));

            return response;
        })
        .catch(() => undefined);

    if (cached) {
        event.waitUntil(refresh);

        return cached;
    }

    return (await refresh) || Response.error();
}

async function networkFirst(event, rule) {
    try {
        const response = await fetch(event.request);
        event.waitUntil(store(rule, event.request, response.clone()));

        return response;
    } catch (error) {
        return (await caches.match(event.request)) || Response.error();
    }
}

async function trim(cache, maxEntries) {
    if (!maxEntries) {
        return;
    }

    const keys = await cache.keys();

    for (let index = 0; index < keys.length - maxEntries; index++) {
        await cache.delete(keys[index]);
    }
}
