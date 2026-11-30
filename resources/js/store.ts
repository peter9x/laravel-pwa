/**
 * Minimal external store shared by the PWA hooks (no dependencies, SSR safe).
 */

/** Chromium-only event fired when the app can be installed. */
export interface BeforeInstallPromptEvent extends Event {
    readonly platforms: string[];
    readonly userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>;
    prompt(): Promise<void>;
}

/** Settings of <InstallPrompt />, from "install_prompt" in config/pwa.php. */
export interface InstallPromptConfig {
    /** Invite visitors to install the app when they open it in the browser. */
    enabled: boolean;
    /** Seconds to wait before showing the prompt. */
    delay: number;
    /** Days the prompt stays hidden after being dismissed. */
    remindAfterDays: number;
    /** App icon shown in the prompt. */
    icon: string | null;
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
    /** Timestamp of the last visit that failed because of the network (see registerInertiaOffline()). */
    lastFailedVisit: number | null;
    registration: ServiceWorkerRegistration | null;
    installPrompt: InstallPromptConfig;
}

const initialState: PwaState = {
    installEvent: null,
    installed: false,
    ios: false,
    updateAvailable: false,
    online: true,
    lastFailedVisit: null,
    registration: null,
    installPrompt: { enabled: true, delay: 0, remindAfterDays: 14, icon: null },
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
