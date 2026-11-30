/**
 * Version of the contract between these helpers and the PHP side of the
 * package: the head tags rendered by @pwaHead and the messages exchanged with
 * the service worker. Must match Pwa::PROTOCOL.
 *
 * The worker ignores messages of a protocol it does not know, and
 * "php artisan pwa:doctor" warns when a published copy of this folder is
 * older than the installed package.
 */
export const PROTOCOL = 2;

/** Messages the page sends to the service worker. */
export type PwaMessageType = 'SKIP_WAITING';

export interface PwaMessage {
    type: PwaMessageType;
    protocol: number;
}

export function message(type: PwaMessageType): PwaMessage {
    return { type, protocol: PROTOCOL };
}
