import { applyUpdate, checkForUpdate } from '../register';
import { usePwaState } from './usePwaState';

export interface PwaUpdate {
    /** A new version was downloaded and is waiting. */
    updateAvailable: boolean;
    /** Switch to the new version (reloads the page). */
    update: () => void;
    /** Manually look for a new version. */
    checkForUpdate: () => Promise<void>;
}

export function usePwaUpdate(): PwaUpdate {
    const { updateAvailable } = usePwaState();

    return { updateAvailable, update: applyUpdate, checkForUpdate };
}
