import type { APIResponse, Page, Route } from '@playwright/test';

/**
 * The server allows one export at a time per user and three for the whole system, and answers 429 otherwise.
 * Parallel workers share the seeded accounts, and the lock is released a moment after the last byte, so a spec that
 * expects a file can meet either limit. Only a 429 is asked again, for a bounded time; the last answer is returned
 * so the spec's own assertion fails with the real status.
 */
const RETRY_WINDOW_MS = 15_000;
const RETRY_PAUSE_MS = 250;

type Attempt<T extends { status(): number }> = () => Promise<T>;

async function untilNot429<T extends { status(): number }>(
    attempt: Attempt<T>,
): Promise<T> {
    const deadline = Date.now() + RETRY_WINDOW_MS;
    let response = await attempt();

    while (response.status() === 429 && Date.now() < deadline) {
        await new Promise((resolve) => setTimeout(resolve, RETRY_PAUSE_MS));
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
