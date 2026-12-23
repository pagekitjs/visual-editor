export interface HandshakeParams {
    origin: string | null;
    session: string | null;
}

/**
 * Build the URL hash string appended to the preview iframe URL for parent-iframe
 * origin & session handshaking.
 */
export function buildHandshakeHash(
    hashPrefix: string,
    origin: string,
    sessionKey: string,
): string {
    const params = new URLSearchParams({
        [`${hashPrefix}_origin`]: origin,
        [`${hashPrefix}_session`]: sessionKey,
    });

    return params.toString();
}

/**
 * Parse `{hashPrefix}_origin` and `{hashPrefix}_session` from a URL hash string.
 */
export function parseHandshakeHash(
    hash: string,
    hashPrefix: string,
): HandshakeParams {
    const clean = hash.startsWith('#') ? hash.slice(1) : hash;

    if (!clean) {
        return { origin: null, session: null };
    }

    const params = new URLSearchParams(clean);
    const origin = params.get(`${hashPrefix}_origin`);
    const session = params.get(`${hashPrefix}_session`);

    return {
        origin: origin && origin.length > 0 ? origin : null,
        session: session && session.length > 0 ? session : null,
    };
}

/**
 * Verify that an incoming `MessageEvent.origin` matches the expected parent origin
 * from the handshake (or same-origin fallback).
 */
export function isAllowedMessageOrigin(
    eventOrigin: string,
    expectedOrigin: string | null,
    currentOrigin: string | null = typeof window !== 'undefined'
        ? window.location.origin
        : null,
): boolean {
    if (!eventOrigin) {
        return false;
    }

    if (expectedOrigin) {
        return eventOrigin === expectedOrigin;
    }

    if (currentOrigin) {
        return eventOrigin === currentOrigin;
    }

    return false;
}
