import { afterEach, beforeEach, expect, test, vi } from 'vitest';

/** The page side of a service worker: its container and one registration. */
let container;
let registration;
let reload;

/** A worker takes control of the page (clients.claim()). */
const takeControl = () => {
    container.controller = {};
    container.dispatchEvent(new Event('controllerchange'));
};

const openPage = async ({ controlled }) => {
    container.controller = controlled ? {} : null;

    const { registerPwa, applyUpdate } = await import('../../resources/js/register.ts');

    registerPwa({ enabledInDev: true });
    await vi.waitFor(() => expect(container.register).toHaveBeenCalled());

    return { applyUpdate };
};

beforeEach(() => {
    vi.resetModules();

    reload = vi.fn();
    registration = Object.assign(new EventTarget(), { waiting: null, installing: null, update: vi.fn() });
    container = Object.assign(new EventTarget(), { controller: null, register: vi.fn(async () => registration) });

    vi.stubGlobal(
        'window',
        Object.assign(new EventTarget(), {
            location: { reload },
            matchMedia: () => Object.assign(new EventTarget(), { matches: false }),
            setInterval: vi.fn(),
        }),
    );
    vi.stubGlobal(
        'document',
        Object.assign(new EventTarget(), {
            readyState: 'complete',
            visibilityState: 'visible',
            querySelector: (selector) =>
                selector.includes('pwa-sw') ? { content: '/sw.js', dataset: { scope: '/', protocol: '2' } } : null,
        }),
    );
    vi.stubGlobal('navigator', { userAgent: '', platform: '', maxTouchPoints: 0, onLine: true, serviceWorker: container });
});

afterEach(() => vi.unstubAllGlobals());

test('the first worker taking control does not reload the page', async () => {
    await openPage({ controlled: false });

    takeControl();

    expect(reload).not.toHaveBeenCalled();
});

test('a new version reloads a page opened before the first worker was installed', async () => {
    const { applyUpdate } = await openPage({ controlled: false });
    takeControl();

    registration.waiting = { postMessage: vi.fn(takeControl) };
    await vi.waitFor(() => {
        applyUpdate();
        expect(registration.waiting.postMessage).toHaveBeenCalledWith({ type: 'SKIP_WAITING', protocol: 2 });
    });

    expect(reload).toHaveBeenCalledOnce();
});

test('a new version reloads a page that was already controlled, once', async () => {
    await openPage({ controlled: true });

    takeControl();
    takeControl();

    expect(reload).toHaveBeenCalledOnce();
});
