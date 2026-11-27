/**
 * Minimal external store shared by the PWA hooks (no dependencies, SSR safe).
 */

/** Chromium-only event fired when the app can be installed. */
export interface BeforeInstallPromptEvent extends Event {
    readonly platforms: string[];
    readonly userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>;
    prompt(): Promise<void>;
}

export interface PwaState {
    /** The deferred install prompt, when the browser offered one. */
    installEvent: BeforeInstallPromptEvent | null;
    /** Running as an installed app (standalone window). */
    installed: boolean;
    /** iOS / iPadOS, where installing is a manual "Add to Home Screen". */
    ios: boolean;
    /** A new version of the app is waiting to be activated. */
    updateAvailable: boolean;
    /** Browser connectivity. */
    online: boolean;
    /** Timestamp of the last Inertia visit that failed because of the network. */
    lastFailedVisit: number | null;
    registration: ServiceWorkerRegistration | null;
}

const initialState: PwaState = {
    installEvent: null,
    installed: false,
    ios: false,
    updateAvailable: false,
    online: true,
    lastFailedVisit: null,
    registration: null,
};

let state: PwaState = initialState;

const listeners = new Set<() => void>();

export function getState(): PwaState {
    return state;
}

/** Snapshot used while server rendering and hydrating. */
export function getServerState(): PwaState {
    return initialState;
}

export function setState(partial: Partial<PwaState>): void {
    state = { ...state, ...partial };
    listeners.forEach((listener) => listener());
}

export function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}
