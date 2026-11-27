import { useSyncExternalStore } from 'react';
import { getServerState, getState, subscribe, type PwaState } from '../store';

/** Raw PWA state. Prefer the specialised hooks below. */
export function usePwaState(): PwaState {
    return useSyncExternalStore(subscribe, getState, getServerState);
}
