import { describe, expect, it } from 'vitest';
import { config, createWorker, ORIGIN, redirected, text } from './harness.js';

const PRECACHE = 'pwa-precache-v1';

const appShell = (strategy, fallback = 'app-shell') =>
    config({ offlineUrl: fallback === 'offline-page' ? '/offline' : null, navigation: { strategy, fallback, appShell: '/' } });

describe('install', () => {
    it('precaches the offline page and the build', async () => {
        const worker = createWorker();
        await worker.install();

        const cache = await worker.cache(PRECACHE);

        expect(await cache.keys()).toEqual(['/offline', '/build/assets/app-1.js']);
        expect(worker.state.skipWaiting).toBe(0);
    });

    it('fails when the offline page cannot be cached', async () => {
        const worker = createWorker(config(), () => undefined);

        await expect(worker.install()).rejects.toThrow();
    });

    it('tolerates precache files that are missing', async () => {
        const worker = createWorker(config(), (path) => (path === '/offline' ? new Response('offline') : undefined));
        await worker.install();

        expect(await (await worker.cache(PRECACHE)).keys()).toEqual(['/offline']);
    });

    it('precaches the app shell, and no offline page, for a single-page app', async () => {
        const worker = createWorker(appShell('app-shell'));
        await worker.install();

        expect(await (await worker.cache(PRECACHE)).keys()).toEqual(['/', '/build/assets/app-1.js']);
    });

    it('fails when the app shell redirects', async () => {
        const worker = createWorker(appShell('app-shell'), (path) => (path === '/' ? redirected() : new Response('ok')));

        await expect(worker.install()).rejects.toThrow('must answer 200 without redirecting');
    });

    it('activates right away with skip_waiting auto', async () => {
        const worker = createWorker(config({ skipWaiting: 'auto' }));
        await worker.install();

        expect(worker.state.skipWaiting).toBe(1);
    });
});

describe('activate', () => {
    it('removes the old caches of this app only', async () => {
        const worker = createWorker();

        for (const name of ['pwa-precache-old', 'pwa-runtime', 'pwa-runtime-gone', 'pwa-runtime-build', 'pwa.admin-precache-v9', 'pwa.admin-runtime-build', 'unrelated']) {
            await worker.cache(name);
        }

        await worker.install();
        await worker.activate();

        expect((await worker.caches.keys()).sort()).toEqual(
            [PRECACHE, 'pwa-runtime-build', 'pwa.admin-precache-v9', 'pwa.admin-runtime-build', 'unrelated'].sort(),
        );
        expect(worker.state.claimed).toBe(true);
    });

    it('only preloads navigations that go to the network first', async () => {
        const networkFirst = createWorker();
        await networkFirst.activate();

        const shell = createWorker(appShell('app-shell'));
        await shell.activate();

        expect(networkFirst.state.navigationPreload).toBe(true);
        expect(shell.state.navigationPreload).toBe(false);
    });
});

describe('messages', () => {
    it('skips waiting for the current protocol and for the 0.1 client', () => {
        const worker = createWorker();

        worker.message({ type: 'SKIP_WAITING', protocol: 2 });
        worker.message({ type: 'SKIP_WAITING' });

        expect(worker.state.skipWaiting).toBe(2);
    });

    it('ignores protocols it does not know and malformed messages', () => {
        const worker = createWorker();

        worker.message({ type: 'SKIP_WAITING', protocol: 99 });
        worker.message({ type: 'SOMETHING_ELSE', protocol: 2 });
        worker.message('SKIP_WAITING');
        worker.message(null);

        expect(worker.state.skipWaiting).toBe(0);
    });
});

describe('navigation: network-first', () => {
    it('answers from the network', async () => {
        const worker = createWorker();
        await worker.install();

        expect(await text(await worker.navigate('/dashboard'))).toBe('network:/dashboard');
    });

    it('uses the preloaded response', async () => {
        const worker = createWorker();
        await worker.install();
        worker.state.requests.length = 0;

        expect(await text(await worker.navigate('/dashboard', { preloadResponse: new Response('preloaded') }))).toBe('preloaded');
        expect(worker.state.requests).toEqual([]);
    });

    it('falls back to the offline page', async () => {
        const worker = createWorker(config(), (path) => new Response(path === '/offline' ? 'offline page' : 'page'));
        await worker.install();
        worker.state.online = false;

        expect(await text(await worker.navigate('/dashboard'))).toBe('offline page');
    });

    it('falls back to the app shell', async () => {
        const worker = createWorker(appShell('network-first'), (path) => new Response(path === '/' ? 'shell' : 'page'));
        await worker.install();
        worker.state.online = false;

        expect(await text(await worker.navigate('/orders/7'))).toBe('shell');
    });

    it('refreshes the app shell whenever a navigation reaches the network', async () => {
        let version = 1;
        const worker = createWorker(appShell('network-first'), (path) => new Response(path === '/' ? `shell ${version}` : 'page'));
        await worker.install();

        version = 2;
        await worker.navigate('/orders/7');
        worker.state.online = false;

        expect(await text(await worker.navigate('/orders/8'))).toBe('shell 2');
    });

    it('leaves navigations to the browser without a fallback', async () => {
        const worker = createWorker(config({ offlineUrl: null, navigation: { fallback: 'none' } }));
        await worker.install();

        expect(await worker.navigate('/dashboard')).toBeUndefined();
    });

    it('leaves navigations outside the allow list and on excluded paths to the browser', async () => {
        const worker = createWorker(config({ navigation: { allow: ['/app', '/app/*'] } }));
        await worker.install();

        expect(await worker.navigate('/marketing')).toBeUndefined();
        expect(await worker.navigate('/api/export')).toBeUndefined();
        expect(await text(await worker.navigate('/app/orders'))).toBe('network:/app/orders');
        expect(await text(await worker.navigate('/app'))).toBe('network:/app');
    });
});

describe('navigation: app-shell', () => {
    it('serves the cached shell for every page without waiting for the network', async () => {
        const worker = createWorker(appShell('app-shell'), (path) => new Response(path === '/' ? 'shell' : 'page'));
        await worker.install();
        worker.state.requests.length = 0;

        expect(await text(await worker.navigate('/orders/7'))).toBe('shell');
        // Only the background refresh of the shell, never the page itself.
        expect(worker.state.requests).toEqual(['/']);
    });

    it('works offline', async () => {
        const worker = createWorker(appShell('app-shell'), () => new Response('shell'));
        await worker.install();
        worker.state.online = false;

        expect(await text(await worker.navigate('/orders/7'))).toBe('shell');
    });

    it('serves the refreshed shell on the next navigation', async () => {
        let version = 1;
        const worker = createWorker(appShell('app-shell'), () => new Response(`shell ${version}`));
        await worker.install();

        version = 2;

        expect(await text(await worker.navigate('/a'))).toBe('shell 1');
        expect(await text(await worker.navigate('/b'))).toBe('shell 2');
    });

    it('never replaces the shell with a redirect or an error', async () => {
        let answer = () => new Response('shell');
        const worker = createWorker(appShell('app-shell'), () => answer());
        await worker.install();

        answer = () => redirected('login page');
        await worker.navigate('/a');

        answer = () => new Response('boom', { status: 500 });
        await worker.navigate('/b');

        expect(await text(await worker.navigate('/c'))).toBe('shell');
    });
});

describe('navigation: cache-first', () => {
    it('keeps each visited page and serves it again without the network', async () => {
        const worker = createWorker(config({ navigation: { strategy: 'cache-first' } }));
        await worker.install();

        expect(await text(await worker.navigate('/docs/intro'))).toBe('network:/docs/intro');

        worker.state.online = false;

        expect(await text(await worker.navigate('/docs/intro'))).toBe('network:/docs/intro');
        expect(await text(await worker.navigate('/docs/other'))).toBe('network:/offline');
    });

    it('bounds the pages it keeps', async () => {
        const worker = createWorker(config({ navigation: { strategy: 'cache-first', maxEntries: 2 } }));
        await worker.install();

        for (const page of ['/a', '/b', '/c']) {
            await worker.navigate(page);
        }

        expect(await (await worker.cache('pwa-runtime-pages')).keys()).toEqual(['/b', '/c']);
    });
});

describe('runtime rules', () => {
    it('serves precached build files from the cache', async () => {
        const worker = createWorker();
        await worker.install();
        worker.state.online = false;

        expect(await text(await worker.fetch('/build/assets/app-1.js', { destination: 'script' }))).toBe('network:/build/assets/app-1.js');
    });

    it('caches other build files on first use (cache-first)', async () => {
        const worker = createWorker();
        await worker.install();

        await worker.fetch('/build/assets/lazy-1.js', { destination: 'script' });
        worker.state.online = false;

        expect(await text(await worker.fetch('/build/assets/lazy-1.js', { destination: 'script' }))).toBe('network:/build/assets/lazy-1.js');
        expect((await worker.cache('pwa-runtime-build')).has('/build/assets/lazy-1.js')).toBe(true);
    });

    it('does not cache error responses', async () => {
        const worker = createWorker(config(), (path) => (path.startsWith('/build/assets/gone') ? undefined : new Response('ok')));
        await worker.install();

        expect((await worker.fetch('/build/assets/gone.js')).status).toBe(404);
        expect((await worker.cache('pwa-runtime-build')).has('/build/assets/gone.js')).toBe(false);
    });

    it('serves images stale while revalidating', async () => {
        let version = 1;
        const worker = createWorker(config(), () => new Response(`image ${version}`));
        await worker.install();

        expect(await text(await worker.fetch('/img/logo.png', { destination: 'image' }))).toBe('image 1');

        version = 2;

        expect(await text(await worker.fetch('/img/logo.png', { destination: 'image' }))).toBe('image 1');
        expect(await text(await worker.fetch('/img/logo.png', { destination: 'image' }))).toBe('image 2');

        worker.state.online = false;

        expect(await text(await worker.fetch('/img/logo.png', { destination: 'image' }))).toBe('image 2');
    });

    it('bounds a cache with max_entries', async () => {
        const worker = createWorker();
        await worker.install();

        for (const image of ['/img/1.png', '/img/2.png', '/img/3.png']) {
            await worker.fetch(image, { destination: 'image' });
        }

        expect(await (await worker.cache('pwa-runtime-image-font')).keys()).toEqual(['/img/2.png', '/img/3.png']);
    });

    it('tries the network first and falls back to the cache (network-first)', async () => {
        let version = 1;
        const rules = [{ paths: ['/reports/*'], destinations: [], strategy: 'network-first', cache: 'reports', maxEntries: null }];
        const worker = createWorker(config({ rules, exclude: [] }), () => new Response(`report ${version}`));
        await worker.install();

        expect(await text(await worker.fetch('/reports/1'))).toBe('report 1');

        version = 2;

        expect(await text(await worker.fetch('/reports/1'))).toBe('report 2');

        worker.state.online = false;

        expect(await text(await worker.fetch('/reports/1'))).toBe('report 2');
        expect((await worker.fetch('/reports/2')).type).toBe('error');
    });

    it('applies the first rule that matches', async () => {
        const rules = [
            { paths: ['/img/live/*'], destinations: [], strategy: 'network-only', cache: 'live', maxEntries: null },
            { paths: [], destinations: ['image'], strategy: 'cache-first', cache: 'image', maxEntries: null },
        ];
        const worker = createWorker(config({ rules, exclude: ['/img/live/*'] }));
        await worker.install();

        expect(await worker.fetch('/img/live/camera.jpg', { destination: 'image' })).toBeUndefined();
        expect(await text(await worker.fetch('/img/logo.png', { destination: 'image' }))).toBe('network:/img/logo.png');
    });

    it('leaves network-only destinations to the browser', async () => {
        const rules = [
            { paths: [], destinations: ['video'], strategy: 'network-only', cache: 'video', maxEntries: null },
            { paths: ['/media/*'], destinations: [], strategy: 'cache-first', cache: 'media', maxEntries: null },
        ];
        const worker = createWorker(config({ rules, exclude: [] }));
        await worker.install();

        expect(await worker.fetch('/media/intro.mp4', { destination: 'video' })).toBeUndefined();
        expect(await text(await worker.fetch('/media/cover.jpg', { destination: 'image' }))).toBe('network:/media/cover.jpg');
    });

    it('never touches network-only paths, other methods, ranges, other origins and Inertia visits', async () => {
        const worker = createWorker();
        await worker.install();

        expect(await worker.fetch('/api/orders')).toBeUndefined();
        expect(await worker.fetch('/build/assets/app-1.js', { method: 'POST' })).toBeUndefined();
        expect(await worker.fetch('/img/video.png', { destination: 'image', headers: { range: 'bytes=0-' } })).toBeUndefined();
        expect(await worker.fetch('https://cdn.example.com/img/logo.png', { destination: 'image' })).toBeUndefined();
        expect(await worker.navigate('/dashboard', { headers: { 'X-Inertia': 'true' } })).toBeUndefined();
        expect(await worker.fetch('/unmatched.json')).toBeUndefined();
    });

    it('sends requests made by an excluded page straight to the network', async () => {
        const worker = createWorker();
        await worker.install();
        worker.state.clients.set('horizon', { url: 'https://acme.test/api/docs' });

        await worker.fetch('/img/chart.png', { destination: 'image', clientId: 'horizon' });

        expect((await worker.cache('pwa-runtime-image-font')).has('/img/chart.png')).toBe(false);
    });
});

describe('push', () => {
    const declarative = {
        web_push: 8030,
        notification: { title: 'Pedido por aprovar', body: 'Férias', tag: 'n-1', navigate: `${ORIGIN}/pedidos/1` },
    };

    it('shows a declarative message in browsers that do not handle it', async () => {
        const worker = createWorker();
        await worker.push(declarative);

        expect(worker.state.notifications).toHaveLength(1);
        expect(worker.state.notifications[0]).toMatchObject({
            title: 'Pedido por aprovar',
            body: 'Férias',
            tag: 'n-1',
            data: { navigate: `${ORIGIN}/pedidos/1` },
        });
    });

    it('leaves the notification to a browser that already proposes it', async () => {
        const worker = createWorker();
        await worker.push(declarative, { notification: { title: 'Pedido por aprovar' } });

        expect(worker.state.notifications).toEqual([]);
    });

    it('shows a plain message, or the text when it is not JSON', async () => {
        const worker = createWorker();
        await worker.push({ title: 'Olá', data: { id: 7 } });
        await worker.push('Só texto');

        expect(worker.state.notifications.map(({ title }) => title)).toEqual(['Olá', 'Só texto']);
        expect(worker.state.notifications[0].data).toEqual({ navigate: null, actions: {}, data: { id: 7 } });
    });

    it('opens the page of the notification', async () => {
        const worker = createWorker();
        worker.state.windows = [{ url: `${ORIGIN}/outra`, focus: () => expect.unreachable() }];
        await worker.push(declarative);

        expect(await worker.tap(worker.state.notifications[0])).toBe(true);
        expect(worker.state.opened).toEqual([`${ORIGIN}/pedidos/1`]);
    });

    it('focuses the window that is already on the page', async () => {
        const worker = createWorker();
        let focused = false;
        worker.state.windows = [{ url: `${ORIGIN}/pedidos/1`, focus: async () => (focused = true) }];
        await worker.push(declarative);
        await worker.tap(worker.state.notifications[0]);

        expect(focused).toBe(true);
        expect(worker.state.opened).toEqual([]);
    });

    it('opens the page of the tapped action', async () => {
        const worker = createWorker();
        await worker.push({ title: 'Olá', navigate: '/a', actions: [{ action: 'b', title: 'B', navigate: '/b' }] });
        await worker.tap(worker.state.notifications[0], 'b');

        expect(worker.state.opened).toEqual([`${ORIGIN}/b`]);
    });

    it('only opens web pages, and nothing without a page', async () => {
        const worker = createWorker();
        await worker.push({ title: 'A', navigate: 'javascript:alert(1)' });
        await worker.push({ title: 'B' });
        await worker.tap(worker.state.notifications[0]);
        await worker.tap(worker.state.notifications[1]);

        expect(worker.state.opened).toEqual([]);
    });
});
