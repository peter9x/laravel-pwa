import { useOnlineStatus } from '../hooks/useOnlineStatus';

export interface OfflineIndicatorProps {
    message?: string;
    /** Shown instead of `message` right after a navigation failed. */
    failedVisitMessage?: string;
    className?: string;
}

/** Small banner shown while the browser is offline. */
export function OfflineIndicator({
    message = 'You are offline.',
    failedVisitMessage = 'You are offline. This page will be available once you reconnect.',
    className = '',
}: OfflineIndicatorProps) {
    const { isOffline, lastFailedVisit } = useOnlineStatus();

    if (!isOffline) {
        return null;
    }

    return (
        <div
            role="status"
            aria-live="polite"
            className={`fixed inset-x-0 top-0 z-50 bg-amber-500 px-4 py-2 text-center text-sm font-medium text-amber-950 ${className}`}
        >
            {lastFailedVisit ? failedVisitMessage : message}
        </div>
    );
}
