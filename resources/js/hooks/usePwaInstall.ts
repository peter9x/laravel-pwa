import { promptInstall } from '../register';
import { usePwaState } from './usePwaState';

export interface PwaInstall {
    /** The browser offered an install prompt: call `install()` from a click handler. */
    canInstall: boolean;
    /** The app is running installed (standalone). */
    isInstalled: boolean;
    /** iOS / iPadOS: there is no prompt, the user must use "Add to Home Screen". */
    isIos: boolean;
    /** True when install instructions should be shown instead of a button (iOS, not installed). */
    needsManualInstall: boolean;
    /** Open the browser install dialog. */
    install: () => Promise<'accepted' | 'dismissed' | 'unavailable'>;
}

export function usePwaInstall(): PwaInstall {
    const { installEvent, installed, ios } = usePwaState();

    return {
        canInstall: installEvent !== null && !installed,
        isInstalled: installed,
        isIos: ios,
        needsManualInstall: ios && !installed,
        install: promptInstall,
    };
}
