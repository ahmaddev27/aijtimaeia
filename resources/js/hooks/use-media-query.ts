import { useSyncExternalStore } from 'react';

/**
 * True while the media query matches. It reads `window.matchMedia` only when subscribed, never
 * at import time, so a component using it can be imported before a test installs its stub.
 */
export function useMediaQuery(query: string, serverValue = false): boolean {
    const subscribe = (callback: () => void) => {
        const list = window.matchMedia(query);

        list.addEventListener('change', callback);

        return () => list.removeEventListener('change', callback);
    };

    return useSyncExternalStore(
        subscribe,
        () => window.matchMedia(query).matches,
        () => serverValue,
    );
}
