/**
 * "Is this page older than what is deployed?" Pages are never cached, so the service worker cannot answer that:
 * the entry file the page runs is compared with the one in the deployed Vite manifest.
 */
const MANIFEST_URL = '/build/manifest.json';
const ENTRY = 'resources/js/app.tsx';

export const VERSION_CHECK_INTERVAL_MS = 15 * 60_000;
/** Shorter than the interval, so a slightly early tick does not cost a whole extra interval. */
const TICK_MS = 60_000;

type Manifest = Record<string, { file?: unknown } | undefined> | null;

export async function isNewerBuildDeployed(
    runningEntryUrl: string,
    fetcher: typeof fetch = fetch,
): Promise<boolean> {
    try {
        const response = await fetcher(MANIFEST_URL, { cache: 'no-store' });

        if (!response.ok) {
            return false;
        }

        const file = ((await response.json()) as Manifest)?.[ENTRY]?.file;

        return (
            typeof file === 'string' &&
            !new URL(runningEntryUrl).pathname.endsWith(`/${file}`)
        );
    } catch {
        return false;
    }
}

/** Runs `check` at most once per interval; a skipped call answers "no". */
export function throttleCheck(
    check: () => Promise<boolean>,
    now: () => number = Date.now,
    interval: number = VERSION_CHECK_INTERVAL_MS,
): () => Promise<boolean> {
    let lastRun = Number.NEGATIVE_INFINITY;

    return async () => {
        if (now() - lastRun < interval) {
            return false;
        }

        lastRun = now();

        return check();
    };
}

/** Checks while the tab is visible and reports a newer build once; returns a function that stops watching. */
export function watchForNewBuild(
    check: () => Promise<boolean>,
    onNewBuild: () => void,
): () => void {
    const run = () => {
        if (document.visibilityState !== 'visible') {
            return;
        }

        void check().then((found) => {
            if (found) {
                stop();
                onNewBuild();
            }
        });
    };
    const timer = setInterval(run, TICK_MS);
    const stop = () => {
        clearInterval(timer);
        document.removeEventListener('visibilitychange', run);
    };

    document.addEventListener('visibilitychange', run);

    return stop;
}
