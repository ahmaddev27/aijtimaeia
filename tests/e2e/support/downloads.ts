import type { APIResponse, Page, Route } from '@playwright/test';

/**
 * Two server limits can answer a file request with 429:
 * - the lock (ExportConcurrencyGuard): one export at a time per user and three for the whole system. Parallel workers
 *   share the seeded accounts and the lock is released a moment after the last byte, so this one clears by itself.
 *   Its answer carries no Retry-After header, so only this one is asked again.
 * - the rate limiter: 10 `export` requests an hour per user (the `letter` routes allow 120 a minute). Every try counts,
 *   and it carries a Retry-After header, so it is returned at once and the spec fails with the real 429.
 * Few tries with growing pauses (1, 2, 3 and 4 seconds) keep the extra requests low and fit the 45 s test timeout. The
 * last answer is returned so the spec's own assertion fails with the real status.
 */
const RETRY_PAUSES_MS = [1000, 2000, 3000, 4000];

type Attempt<T extends { status(): number; headers(): Record<string, string> }> =
    () => Promise<T>;

const isLockBusy = (response: {
    status(): number;
    headers(): Record<string, string>;
}) => response.status() === 429 && !('retry-after' in response.headers());

async function untilNot429<
    T extends { status(): number; headers(): Record<string, string> },
>(attempt: Attempt<T>): Promise<T> {
    let response = await attempt();

    for (const pause of RETRY_PAUSES_MS) {
        if (!isLockBusy(response)) {
            break;
        }

        await new Promise((resolve) => setTimeout(resolve, pause));
        response = await attempt();
    }

    return response;
}

/** `page.request.get` that asks again while the answer is 429. */
export function getFile(page: Page, url: string): Promise<APIResponse> {
    return untilNot429(() => page.request.get(url));
}

/**
 * For a click that starts a download: the matching requests of the page are asked again while the answer is 429, and
 * the browser only sees the last answer, so the download event fires once it really starts. Call before the click.
 */
export async function retryDownloadsOn429(
    page: Page,
    url: RegExp | string,
): Promise<void> {
    await page.route(url, async (route: Route) => {
        const response = await untilNot429(() => route.fetch());

        await route.fulfill({ response });
    });
}
