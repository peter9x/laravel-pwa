import { useState } from 'react';
import { usePwaUpdate } from '../hooks/usePwaUpdate';

export interface UpdatePromptProps {
    message?: string;
    updateLabel?: string;
    dismissLabel?: string;
    className?: string;
}

/**
 * Tells the user a new version is ready and lets them switch when it suits
 * them (the page reloads), instead of swapping assets mid-session.
 */
export function UpdatePrompt({
    message = 'A new version is available.',
    updateLabel = 'Update',
    dismissLabel = 'Later',
    className = '',
}: UpdatePromptProps) {
    const { updateAvailable, update } = usePwaUpdate();
    const [dismissed, setDismissed] = useState(false);

    if (!updateAvailable || dismissed) {
        return null;
    }

    return (
        <div
            role="alert"
            className={`fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-sm items-center gap-3 rounded-3xl border border-neutral-200 bg-white p-4 text-neutral-900 shadow-lg dark:border-neutral-800 dark:bg-neutral-900 dark:text-neutral-100 ${className}`}
        >
            <p className="flex-1 text-sm font-medium">{message}</p>
            <button
                type="button"
                onClick={() => setDismissed(true)}
                className="rounded-lg px-3 py-1.5 text-sm font-medium text-neutral-600 hover:bg-neutral-100 dark:text-neutral-300 dark:hover:bg-neutral-800"
            >
                {dismissLabel}
            </button>
            <button
                type="button"
                onClick={update}
                className="rounded-lg bg-neutral-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-neutral-700 dark:bg-white dark:text-neutral-900 dark:hover:bg-neutral-200"
            >
                {updateLabel}
            </button>
        </div>
    );
}
