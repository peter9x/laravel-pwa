import { useCallback, useState, useSyncExternalStore } from 'react';
import { usePwaInstall } from '../hooks/usePwaInstall';

const STORAGE_KEY = 'pwa:install-dismissed';

export interface InstallPromptProps {
    title?: string;
    description?: string;
    installLabel?: string;
    dismissLabel?: string;
    /** Shown on iOS / iPadOS, where the user has to install manually. */
    iosInstructions?: string;
    /** Days before the prompt is shown again after being dismissed. */
    remindAfterDays?: number;
    className?: string;
}

/**
 * Install banner: a button where the browser supports prompting, and
 * "Add to Home Screen" instructions on iOS. Hidden once installed or dismissed.
 */
export function InstallPrompt({
    title = 'Install the app',
    description = 'Add it to your home screen for a faster, full-screen experience.',
    installLabel = 'Install',
    dismissLabel = 'Not now',
    iosInstructions = 'Tap the Share button, then "Add to Home Screen".',
    remindAfterDays = 14,
    className = '',
}: InstallPromptProps) {
    const { canInstall, needsManualInstall, install } = usePwaInstall();
    // Dismissed in this tab since it rendered.
    const [dismissedNow, setDismissedNow] = useState(false);
    // Dismissed earlier (or in another tab). Hidden during SSR, to avoid a flash.
    const dismissedBefore = useSyncExternalStore(
        subscribeToStorage,
        useCallback(() => wasDismissedRecently(remindAfterDays), [remindAfterDays]),
        () => true,
    );

    if (dismissedNow || dismissedBefore || (!canInstall && !needsManualInstall)) {
        return null;
    }

    const dismiss = () => {
        setDismissedNow(true);

        try {
            window.localStorage.setItem(STORAGE_KEY, String(Date.now()));
        } catch {
            // Storage unavailable (private mode): dismissed for this visit only.
        }
    };

    return (
        <div
            role="dialog"
            aria-labelledby="pwa-install-title"
            aria-describedby="pwa-install-description"
            className={`fixed inset-x-4 bottom-4 z-50 mx-auto max-w-sm rounded-xl border border-neutral-200 bg-white p-4 text-neutral-900 shadow-lg dark:border-neutral-800 dark:bg-neutral-900 dark:text-neutral-100 ${className}`}
        >
            <p id="pwa-install-title" className="text-sm font-semibold">
                {title}
            </p>
            <p id="pwa-install-description" className="mt-1 text-sm text-neutral-600 dark:text-neutral-400">
                {canInstall ? description : iosInstructions}
            </p>
            <div className="mt-3 flex justify-end gap-2">
                <button
                    type="button"
                    onClick={dismiss}
                    className="rounded-lg px-3 py-1.5 text-sm font-medium text-neutral-600 hover:bg-neutral-100 dark:text-neutral-300 dark:hover:bg-neutral-800"
                >
                    {dismissLabel}
                </button>
                {canInstall && (
                    <button
                        type="button"
                        onClick={() => void install().then((outcome) => outcome === 'dismissed' && dismiss())}
                        className="rounded-lg bg-neutral-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900 dark:hover:bg-neutral-200"
                    >
                        {installLabel}
                    </button>
                )}
            </div>
        </div>
    );
}

function subscribeToStorage(onChange: () => void): () => void {
    const listener = (event: StorageEvent) => {
        if (event.key === STORAGE_KEY) {
            onChange();
        }
    };

    window.addEventListener('storage', listener);

    return () => window.removeEventListener('storage', listener);
}

function wasDismissedRecently(days: number): boolean {
    try {
        const dismissedAt = Number(window.localStorage.getItem(STORAGE_KEY));

        return dismissedAt > 0 && Date.now() - dismissedAt < days * 24 * 60 * 60 * 1000;
    } catch {
        return false;
    }
}
