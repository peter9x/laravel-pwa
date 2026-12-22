import { message, PROTOCOL } from './protocol';
import { getState, setState, type BeforeInstallPromptEvent } from './store';

export interface RegisterPwaOptions {
    /**
     * Name of the PWA (a key of "apps" in config/pwa.php) whose head tags
     * should be used. Only needed when a page renders more than one @pwaHead.
     */
    app?: string;
    /**
     * Register the service worker while running the Vite dev server.
     * Off by default: a caching worker makes development confusing.
     */
    enabledInDev?: boolean;
    /** How often (ms) an open tab checks for a new version. Defaults to one hour. */
    updateInterval?: number;
}

let started = false;

/**
 * Wire up the PWA: install prompt, connectivity, updates and the service worker.
 *
 * Call it once, as early as possible (top of your entry point): the
 * `beforeinstallprompt` event may fire before the app renders.
 *
 * Framework agnostic. With Inertia, also call registerInertiaOffline() from
 * "./inertia".
 */
export function registerPwa(options: RegisterPwaOptions = {}): void {
    if (typeof window === 'undefined' || started) {
        return;
    }

    started = true;

    readInstallPromptConfig(options.app);
    trackInstallation();
    trackConnectivity();

    const meta = headTag('pwa-sw', options.app);

    if (!meta || !('serviceWorker' in navigator)) {
        return;
    }

    const protocol = Number(meta.dataset.protocol ?? PROTOCOL);

    if (protocol !== PROTOCOL) {
        console.warn(
            `[pwa] the frontend helpers (protocol ${PROTOCOL}) do not match the installed peter9x/laravel-pwa (protocol ${protocol}). Update your copy: php artisan pwa:doctor`,
        );
    }

    if (import.meta.env.DEV && !options.enabledInDev) {
        return;
    }

    const url = meta.content;
    const scope = meta.dataset.scope || '/';
    const register = () => void registerServiceWorker(url, scope, options.updateInterval ?? 60 * 60 * 1000);

    if (document.readyState === 'complete') {
        register();
    } else {
        // Never compete with the first page load.
        window.addEventListener('load', register, { once: true });
    }
}

/** Show the browser install dialog. Resolves with the user's choice. */
export async function promptInstall(): Promise<'accepted' | 'dismissed' | 'unavailable'> {
    const { installEvent } = getState();

    if (!installEvent) {
        return 'unavailable';
    }

    await installEvent.prompt();
    const { outcome } = await installEvent.userChoice;

    // The event can only be used once.
    setState({ installEvent: null });

    return outcome;
}

/** Activate the waiting service worker; the page reloads once it takes control. */
export function applyUpdate(): void {
    const { registration } = getState();

    if (registration?.waiting) {
        registration.waiting.postMessage(message('SKIP_WAITING'));
    } else {
        window.location.reload();
    }
}

/** Ask the browser to look for a new version right now. */
export async function checkForUpdate(): Promise<void> {
    try {
        await getState().registration?.update();
    } catch {
        // Offline or the server is unreachable: try again later.
    }
}

/** A tag rendered by @pwaHead: the one of the given app, or the first one. */
function headTag(name: string, app?: string): HTMLMetaElement | null {
    const selector = `meta[name="${name}"]`;

    return document.querySelector<HTMLMetaElement>(app ? `${selector}[data-app="${CSS.escape(app)}"]` : selector);
}

/** Settings rendered by @pwaHead from "install_prompt" in config/pwa.php. */
function readInstallPromptConfig(app?: string): void {
    const meta = headTag('pwa-install-prompt', app);

    if (!meta) {
        return;
    }

    const { installPrompt } = getState();
    const number = (value: string | undefined, fallback: number) => {
        const parsed = Number(value);

        return value !== undefined && Number.isFinite(parsed) && parsed >= 0 ? parsed : fallback;
    };

    setState({
        installPrompt: {
            enabled: meta.content !== 'false',
            delay: number(meta.dataset.delay, installPrompt.delay),
            remindAfterDays: number(meta.dataset.remindAfterDays, installPrompt.remindAfterDays),
            icon: meta.dataset.icon || null,
        },
    });
}

function trackInstallation(): void {
    const standalone = window.matchMedia('(display-mode: standalone)');
    const isStandalone = () => standalone.matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;

    const ios =
        /iphone|ipad|ipod/i.test(navigator.userAgent) ||
        // iPadOS identifies itself as a Mac.
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    setState({ installed: isStandalone(), ios });

    standalone.addEventListener('change', () => setState({ installed: isStandalone() }));

    window.addEventListener('beforeinstallprompt', (event) => {
        // Keep the event to trigger the prompt from our own UI.
        event.preventDefault();
        setState({ installEvent: event as BeforeInstallPromptEvent });
    });

    window.addEventListener('appinstalled', () => {
        setState({ installEvent: null, installed: true });
    });
}

function trackConnectivity(): void {
    setState({ online: navigator.onLine });

    window.addEventListener('online', () => setState({ online: true, lastFailedVisit: null }));
    window.addEventListener('offline', () => setState({ online: false }));
}

async function registerServiceWorker(url: string, scope: string, updateInterval: number): Promise<void> {
    // Once a worker controls the page, a controller change means a new version
    // took over (from this tab or another one): reload to get assets that match
    // it. The first worker taking control is not an update, but the next is,
    // even if the page has been open since before the first one was installed.
    let controlled = Boolean(navigator.serviceWorker.controller);
    let reloading = false;

    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (!controlled) {
            controlled = true;
        } else if (!reloading) {
            reloading = true;
            window.location.reload();
        }
    });

    try {
        const registration = await navigator.serviceWorker.register(url, { scope, updateViaCache: 'none' });

        setState({ registration });

        if (registration.waiting && navigator.serviceWorker.controller) {
            setState({ updateAvailable: true });
        }

        registration.addEventListener('updatefound', () => {
            const worker = registration.installing;

            worker?.addEventListener('statechange', () => {
                if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                    setState({ updateAvailable: true });
                }
            });
        });

        // Long-lived tabs and installed apps rarely reload: look for updates
        // periodically and whenever the app comes back to the foreground.
        window.setInterval(() => void checkForUpdate(), updateInterval);

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                void checkForUpdate();
            }
        });
    } catch (error) {
        console.error('[pwa] service worker registration failed', error);
    }
}
