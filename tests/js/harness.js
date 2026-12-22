/*
 * Runs resources/sw/sw.js outside a browser, against in-memory fakes of the
 * service worker globals (caches, fetch, clients, registration).
 */
import { readFileSync } from 'node:fs';

const source = readFileSync(new URL('../../resources/sw/sw.js', import.meta.url), 'utf8');

export const ORIGIN = 'https://acme.test';

const keyOf = (request) => {
    const url = new URL(typeof request === 'string' ? request : request.url, ORIGIN);

    return url.pathname + url.search;
};

class FakeRequest {
    constructor(url, init = {}) {
        this.url = new URL(url, ORIGIN).href;
        this.method = 'GET';
        this.mode = 'cors';
        this.destination = '';
        this.headers = new Headers(init.headers);
        this.cache = init.cache;
    }
}

class FakeCache {
    entries = new Map();

    constructor(fetch) {
        this.fetch = fetch;
    }

    async match(request) {
        return this.entries.get(keyOf(request))?.clone();
    }

    async put(request, response) {
        this.entries.set(keyOf(request), response);
    }

    async add(request) {
        const response = await this.fetch(request);

        if (!response.ok) {
            throw new TypeError(`bad response for ${keyOf(request)}`);
        }

        await this.put(request, response);
    }

    async delete(request) {
        return this.entries.delete(keyOf(request));
    }

    async keys() {
        return [...this.entries.keys()];
    }

    has(path) {
        return this.entries.has(path);
    }
}

class FakeCacheStorage {
    stores = new Map();

    constructor(fetch) {
        this.fetch = fetch;
    }

    async open(name) {
        if (!this.stores.has(name)) {
            this.stores.set(name, new FakeCache(this.fetch));
        }

        return this.stores.get(name);
    }

    async keys() {
        return [...this.stores.keys()];
    }

    async delete(name) {
        return this.stores.delete(name);
    }

    async match(request, options = {}) {
        const stores = options.cacheName ? [this.stores.get(options.cacheName)] : [...this.stores.values()];

        for (const store of stores) {
            const response = await store?.match(request);

            if (response) {
                return response;
            }
        }

        return undefined;
    }
}

/** What config/pwa.php produces by default (see ServiceWorkerBuilder). */
export function config(overrides = {}) {
    const { navigation, ...rest } = overrides;

    return {
        version: 'v1',
        protocol: 2,
        debug: false,
        app: 'default',
        cachePrefix: 'pwa',
        skipWaiting: 'prompt',
        offlineUrl: '/offline',
        navigation: {
            strategy: 'network-first',
            fallback: 'offline-page',
            appShell: null,
            allow: ['/*'],
            maxEntries: 50,
            ...navigation,
        },
        buildPath: '/build/',
        precache: ['/build/assets/app-1.js'],
        exclude: ['/api/*'],
        rules: [
            { paths: ['/api/*'], destinations: [], strategy: 'network-only', cache: 'api', maxEntries: null },
            { paths: ['/build/*'], destinations: [], strategy: 'cache-first', cache: 'build', maxEntries: null },
            { paths: [], destinations: ['image', 'font'], strategy: 'stale-while-revalidate', cache: 'image-font', maxEntries: 2 },
        ],
        ...rest,
    };
}

export function redirected(body = 'login') {
    const response = new Response(body, { status: 200 });
    Object.defineProperty(response, 'redirected', { value: true });
    // clone() of a real Response loses the override.
    response.clone = () => redirected(body);

    return response;
}

/**
 * @param {object} pwaConfig  The injected self.__PWA_CONFIG__.
 * @param {(path: string) => Response | undefined} network  Answers of the server; undefined is a 404.
 */
export function createWorker(pwaConfig = config(), network = (path) => new Response(`network:${path}`)) {
    const state = {
        online: true,
        requests: [],
        skipWaiting: 0,
        claimed: false,
        navigationPreload: null,
        clients: new Map(),
        windows: [],
        opened: [],
        notifications: [],
        network,
    };

    const fetch = async (request) => {
        const path = keyOf(request);
        state.requests.push(path);

        if (!state.online) {
            throw new TypeError('Failed to fetch');
        }

        return state.network(path) ?? new Response('not found', { status: 404 });
    };

    const listeners = {};
    const caches = new FakeCacheStorage(fetch);

    const self = {
        __PWA_CONFIG__: pwaConfig,
        location: new URL(ORIGIN),
        addEventListener: (type, listener) => (listeners[type] = listener),
        skipWaiting: async () => void state.skipWaiting++,
        registration: {
            showNotification: async (title, options) => void state.notifications.push({ title, ...options }),
            navigationPreload: {
                enable: async () => void (state.navigationPreload = true),
                disable: async () => void (state.navigationPreload = false),
            },
        },
        clients: {
            claim: async () => void (state.claimed = true),
            get: async (id) => state.clients.get(id),
            matchAll: async () => state.windows,
            openWindow: async (url) => void state.opened.push(url),
        },
    };

    new Function('self', 'caches', 'fetch', 'Request', 'Response', 'URL', 'console', source)(
        self, caches, fetch, FakeRequest, Response, URL, console,
    );

    const lifecycle = async (type, event = {}) => {
        const pending = [];
        listeners[type]({ ...event, waitUntil: (promise) => pending.push(promise) });
        await Promise.all(pending);
    };

    return {
        state,
        caches,
        install: () => lifecycle('install'),
        activate: () => lifecycle('activate'),
        /** A push message with this body (a string is sent as it is). */
        push: (body, event = {}) => {
            const raw = typeof body === 'string' ? body : JSON.stringify(body);

            return lifecycle('push', { data: body === null ? null : { json: () => JSON.parse(raw), text: () => raw }, ...event });
        },
        /** Tap a notification the worker showed (or one of its actions). */
        tap: async (notification, action = '') => {
            let closed = false;
            await lifecycle('notificationclick', { action, notification: { ...notification, close: () => (closed = true) } });

            return closed;
        },
        message: (data) => listeners.message({ data }),
        cache: async (name) => caches.open(name),

        /**
         * Dispatch a fetch event. Resolves with the response of the worker,
         * or undefined when it left the request to the browser.
         */
        async fetch(path, { mode = 'cors', destination = '', method = 'GET', headers = {}, clientId, preloadResponse } = {}) {
            const request = new FakeRequest(path, { headers });
            Object.assign(request, { mode, destination, method });

            const pending = [];
            let answer;

            listeners.fetch({
                request,
                clientId,
                preloadResponse: Promise.resolve(preloadResponse),
                waitUntil: (promise) => pending.push(promise),
                respondWith: (promise) => (answer = promise),
            });

            const response = await answer;
            await Promise.all(pending);

            return response;
        },

        navigate(path, options = {}) {
            return this.fetch(path, { mode: 'navigate', destination: 'document', ...options });
        },
    };
}

export const text = async (response) => (response ? response.text() : undefined);
