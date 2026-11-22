/** Registers the service worker (static assets only; pages and data stay on the network). */
export function registerServiceWorker(): void {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js', { scope: '/' })
            .catch(() => undefined);
    });
}

/** iPhone/iPad (including iPadOS, which reports a Mac user agent with touch). */
export function isIosDevice(userAgent: string, maxTouchPoints = 0): boolean {
    if (/iphone|ipad|ipod/i.test(userAgent)) {
        return true;
    }

    return /macintosh/i.test(userAgent) && maxTouchPoints > 1;
}

export function isStandaloneDisplay(): boolean {
    const iosStandalone = (navigator as { standalone?: boolean }).standalone;

    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        iosStandalone === true
    );
}
