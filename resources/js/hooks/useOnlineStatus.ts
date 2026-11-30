import { usePwaState } from './usePwaState';

export interface OnlineStatus {
    isOnline: boolean;
    isOffline: boolean;
    /** Timestamp of the last Inertia visit that failed while offline, if any. */
    lastFailedVisit: number | null;
}

export function useOnlineStatus(): OnlineStatus {
    const { online, lastFailedVisit } = usePwaState();

    return { isOnline: online, isOffline: !online, lastFailedVisit };
}
