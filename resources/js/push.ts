/**
 * Push subscription of this device. The application stores it on the server
 * and sends the messages; the service worker shows them.
 */

/**
 * The browser can receive push messages here. On iOS / iPadOS only the app
 * installed on the Home Screen can (16.4+), never a browser tab.
 */
export function isPushSupported(): boolean {
    return typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

/** The current subscription of this device, if there is one. */
export async function getPushSubscription(): Promise<PushSubscription | null> {
    if (!isPushSupported()) {
        return null;
    }

    const registration = await navigator.serviceWorker.getRegistration();

    return (await registration?.pushManager.getSubscription()) ?? null;
}

/**
 * Ask for permission and subscribe this device. Call it straight from a click
 * handler: browsers refuse to ask without a user gesture.
 *
 * @param publicKey  VAPID public key of the server (base64url).
 * @returns The subscription to store on the server, or null when the user refused.
 */
export async function subscribeToPush(publicKey: string): Promise<PushSubscription | null> {
    if (!isPushSupported()) {
        throw new Error('[pwa] push is not supported here');
    }

    if ((await Notification.requestPermission()) !== 'granted') {
        return null;
    }

    if (!(await navigator.serviceWorker.getRegistration())) {
        throw new Error('[pwa] the service worker is not registered');
    }

    const { pushManager } = await navigator.serviceWorker.ready;
    const key = decodeKey(publicKey);
    const current = await pushManager.getSubscription();

    if (current) {
        if (sameKey(current.options.applicationServerKey, key)) {
            return current;
        }

        // The server changed its key: messages to the old subscription would be refused.
        await current.unsubscribe();
    }

    return pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
}

/** Remove the subscription of this device. Returns the one removed, to delete it on the server. */
export async function unsubscribeFromPush(): Promise<PushSubscription | null> {
    const subscription = await getPushSubscription();

    await subscription?.unsubscribe();

    return subscription;
}

function decodeKey(value: string): Uint8Array<ArrayBuffer> {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
    const binary = atob(base64.padEnd(Math.ceil(base64.length / 4) * 4, '='));
    const bytes = new Uint8Array(binary.length);

    for (let index = 0; index < binary.length; index++) {
        bytes[index] = binary.charCodeAt(index);
    }

    return bytes;
}

function sameKey(current: ArrayBuffer | null, key: Uint8Array): boolean {
    if (!current) {
        return false;
    }

    const bytes = new Uint8Array(current);

    return bytes.length === key.length && bytes.every((byte, index) => byte === key[index]);
}
