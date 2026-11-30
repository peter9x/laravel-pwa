import { router } from '@inertiajs/react';
import { setState } from './store';

let started = false;

/**
 * Optional Inertia integration: a visit that cannot reach the server keeps
 * the current page on screen and lets <OfflineIndicator /> tell the user,
 * instead of throwing.
 *
 * Call it once, next to registerPwa().
 */
export function registerInertiaOffline(): void {
    if (typeof window === 'undefined' || started) {
        return;
    }

    started = true;

    router.on('exception', (event) => {
        if (!navigator.onLine) {
            event.preventDefault();
            setState({ online: false, lastFailedVisit: Date.now() });
        }
    });
}
