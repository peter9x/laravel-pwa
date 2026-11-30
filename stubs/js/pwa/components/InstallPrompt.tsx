import { useCallback, useEffect, useState, useSyncExternalStore } from 'react';
import { usePwaInstall } from '../hooks/usePwaInstall';
import { usePwaState } from '../hooks/usePwaState';

const STORAGE_KEY = 'pwa:install-dismissed';

export interface InstallPromptProps {
    /**
     * Show the prompt when the app is opened in the browser.
     * Defaults to "install_prompt.enabled" in config/pwa.php.
     */
    enabled?: boolean;
    /** Seconds to wait before showing it. Defaults to "install_prompt.delay". */
    delay?: number;
    /**
     * Days before it is shown again after being dismissed; `0` shows it again
     * the next time the app is opened. Defaults to "install_prompt.remind_after_days".
     */
    remindAfterDays?: number;
    /** App icon. Defaults to the generated 192x192 icon; `null` hides it. */
    icon?: string | null;
    title?: string;
    description?: string;
    installLabel?: string;
    dismissLabel?: string;
    /** The two steps shown on iOS / iPadOS, where the user has to install manually. */
    iosSteps?: [share: string, addToHomeScreen: string];
    className?: string;
    /** Classes of the install button, e.g. your brand colours. */
    installClassName?: string;
}

/**
 * Install dialog shown when the app is opened in the browser: a button where
 * the browser supports prompting, and the "Add to Home Screen" steps on iOS.
 * Hidden once installed, dismissed, or when disabled in config/pwa.php.
 */
export function InstallPrompt({
    enabled,
    delay,
    remindAfterDays,
    icon,
    title = 'Install the app',
    description = 'Add it to your home screen: full screen and available offline.',
    installLabel = 'Install',
    dismissLabel = 'Not now',
    iosSteps = ['Tap Share in the browser toolbar.', 'Choose "Add to Home Screen".'],
    className = '',
    installClassName = 'bg-neutral-900 text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900 dark:hover:bg-neutral-200',
}: InstallPromptProps) {
    const { installPrompt: config } = usePwaState();
    const { canInstall, needsManualInstall, install } = usePwaInstall();

    const isEnabled = enabled ?? config.enabled;
    const delaySeconds = delay ?? config.delay;
    const remindDays = remindAfterDays ?? config.remindAfterDays;
    const iconUrl = icon === undefined ? config.icon : icon;

    // Dismissed in this tab since it rendered.
    const [dismissedNow, setDismissedNow] = useState(false);
    // Dismissed earlier (or in another tab). Hidden during SSR, to avoid a flash.
    const dismissedBefore = useSyncExternalStore(
        subscribeToStorage,
        useCallback(() => wasDismissedRecently(remindDays), [remindDays]),
        () => true,
    );
    const [delayElapsed, setDelayElapsed] = useState(false);

    useEffect(() => {
        const timer = window.setTimeout(() => setDelayElapsed(true), delaySeconds * 1000);

        return () => window.clearTimeout(timer);
    }, [delaySeconds]);

    const dismiss = useCallback(() => {
        setDismissedNow(true);

        try {
            // Without a reminder period, only remember it until the app is closed.
            (remindDays > 0 ? window.localStorage : window.sessionStorage).setItem(STORAGE_KEY, String(Date.now()));
        } catch {
            // Storage unavailable (private mode): dismissed for this visit only.
        }
    }, [remindDays]);

    const visible = isEnabled && delayElapsed && !dismissedNow && !dismissedBefore && (canInstall || needsManualInstall);

    useEffect(() => {
        if (!visible) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                dismiss();
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [visible, dismiss]);

    if (!visible) {
        return null;
    }

    return (
        <div
            className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 pb-[max(1rem,env(safe-area-inset-bottom))]"
            onClick={(event) => event.target === event.currentTarget && dismiss()}
        >
            {/* Concentric corners: card radius (28px) = padding (16px) + radius of the icon and buttons (12px). */}
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="pwa-install-title"
                aria-describedby="pwa-install-description"
                className={`w-full max-w-sm rounded-[28px] bg-white p-4 text-neutral-900 shadow-xl dark:bg-neutral-900 dark:text-neutral-100 ${className}`}
            >
                <div className="flex items-start gap-4">
                    {iconUrl && <img src={iconUrl} alt="" width={48} height={48} className="size-12 shrink-0 rounded-xl" />}
                    <div className="min-w-0">
                        <p id="pwa-install-title" className="text-base font-semibold">
                            {title}
                        </p>
                        <p id="pwa-install-description" className="mt-0.5 text-sm text-neutral-600 dark:text-neutral-400">
                            {description}
                        </p>
                    </div>
                </div>
                {!canInstall && (
                    <ol className="mt-4 flex flex-col gap-3 text-sm">
                        <li className="flex items-center gap-3">
                            <ShareIcon />
                            <span>1. {iosSteps[0]}</span>
                        </li>
                        <li className="flex items-center gap-3">
                            <AddIcon />
                            <span>2. {iosSteps[1]}</span>
                        </li>
                    </ol>
                )}
                <div className="mt-5 flex flex-col gap-2">
                    {canInstall && (
                        <button
                            type="button"
                            autoFocus
                            onClick={() => void install().then((outcome) => outcome === 'dismissed' && dismiss())}
                            className={`w-full rounded-xl px-4 py-3 text-sm font-semibold ${installClassName}`}
                        >
                            {installLabel}
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={dismiss}
                        className="w-full rounded-xl border border-neutral-300 px-4 py-3 text-sm font-semibold hover:bg-neutral-100 dark:border-neutral-700 dark:hover:bg-neutral-800"
                    >
                        {dismissLabel}
                    </button>
                </div>
            </div>
        </div>
    );
}

const iconProps = {
    'aria-hidden': true,
    width: 20,
    height: 20,
    viewBox: '0 0 24 24',
    fill: 'none',
    stroke: 'currentColor',
    strokeWidth: 2,
    strokeLinecap: 'round',
    strokeLinejoin: 'round',
    className: 'shrink-0',
} as const;

/** The iOS "Share" glyph. */
function ShareIcon() {
    return (
        <svg {...iconProps}>
            <path d="M12 3v12" />
            <path d="m8 7 4-4 4 4" />
            <path d="M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1" />
        </svg>
    );
}

/** The iOS "Add to Home Screen" glyph. */
function AddIcon() {
    return (
        <svg {...iconProps}>
            <rect x="3" y="3" width="18" height="18" rx="3" />
            <path d="M12 8v8" />
            <path d="M8 12h8" />
        </svg>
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
        if (window.sessionStorage.getItem(STORAGE_KEY)) {
            return true;
        }

        const dismissedAt = Number(window.localStorage.getItem(STORAGE_KEY));

        return dismissedAt > 0 && Date.now() - dismissedAt < days * 24 * 60 * 60 * 1000;
    } catch {
        return false;
    }
}
