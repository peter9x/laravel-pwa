import { useCallback, useEffect, useState } from 'react';
import { getPushSubscription, isPushSupported, subscribeToPush, unsubscribeFromPush } from '../push';
import { usePwaState } from './usePwaState';

export interface PwaPush {
    /** The state below was read from the browser. */
    ready: boolean;
    /** This browser can receive push messages (on iOS, only the installed app). */
    supported: boolean;
    /** What the user answered; "denied" can only be undone in the settings of the device. */
    permission: NotificationPermission;
    /** The subscription of this device. */
    subscription: PushSubscription | null;
    /** Ask for permission and subscribe. Call it from a click handler. Null when the user refused. */
    subscribe: (publicKey: string) => Promise<PushSubscription | null>;
    /** Remove the subscription. Returns the one removed, to delete it on the server. */
    unsubscribe: () => Promise<PushSubscription | null>;
}

type State = Pick<PwaPush, 'ready' | 'supported' | 'permission' | 'subscription'>;

const initialState: State = { ready: false, supported: false, permission: 'default', subscription: null };

async function readState(): Promise<State> {
    const supported = isPushSupported();

    return {
        ready: true,
        supported,
        permission: supported ? Notification.permission : 'default',
        subscription: await getPushSubscription().catch(() => null),
    };
}

/** Push subscription of this device. Storing it on the server is up to the application. */
export function usePwaPush(): PwaPush {
    // The service worker registers after the page loads.
    const { registration } = usePwaState();
    const [state, setState] = useState<State>(initialState);

    useEffect(() => {
        let active = true;

        void readState().then((next) => {
            if (active) {
                setState(next);
            }
        });

        return () => {
            active = false;
        };
    }, [registration]);

    const subscribe = useCallback(async (publicKey: string) => {
        try {
            return await subscribeToPush(publicKey);
        } finally {
            setState(await readState());
        }
    }, []);

    const unsubscribe = useCallback(async () => {
        try {
            return await unsubscribeFromPush();
        } finally {
            setState(await readState());
        }
    }, []);

    return { ...state, subscribe, unsubscribe };
}
