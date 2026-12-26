import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    isNewerBuildDeployed,
    throttleCheck,
    VERSION_CHECK_INTERVAL_MS,
    watchForNewBuild,
} from './app-version';

const RUNNING = 'http://localhost/build/assets/app-old111.js';

const manifest = (file: string) => ({
    'resources/js/app.tsx': { file },
});

const answering = (body: unknown, status = 200) =>
    vi.fn<typeof fetch>(
        async () => new Response(JSON.stringify(body), { status }),
    );

describe('isNewerBuildDeployed', () => {
    it('answers no while the deployed entry is the running one', async () => {
        const fetcher = answering(manifest('assets/app-old111.js'));

        expect(await isNewerBuildDeployed(RUNNING, fetcher)).toBe(false);
        expect(fetcher).toHaveBeenCalledWith('/build/manifest.json', {
            cache: 'no-store',
        });
    });

    it('answers yes when another entry file is deployed', async () => {
        const fetcher = answering(manifest('assets/app-new222.js'));

        expect(await isNewerBuildDeployed(RUNNING, fetcher)).toBe(true);
    });

    it.each([
        ['a 404', answering(manifest('assets/app-new222.js'), 404)],
        ['a manifest without the entry', answering({})],
        ['a null manifest', answering(null)],
        ['an entry without a file', answering({ 'resources/js/app.tsx': {} })],
        [
            'a body that is not JSON',
            vi.fn<typeof fetch>(async () => new Response('<html>')),
        ],
        [
            'a network error',
            vi.fn<typeof fetch>(async () => {
                throw new TypeError('offline');
            }),
        ],
    ])('answers no on %s', async (_case, fetcher) => {
        expect(await isNewerBuildDeployed(RUNNING, fetcher)).toBe(false);
    });
});

describe('throttleCheck', () => {
    it('runs at once, then at most once per interval', async () => {
        let time = 0;
        const check = vi.fn(async () => true);
        const throttled = throttleCheck(check, () => time);

        expect(await throttled()).toBe(true);
        time = VERSION_CHECK_INTERVAL_MS - 1;
        expect(await throttled()).toBe(false);
        time = VERSION_CHECK_INTERVAL_MS;
        expect(await throttled()).toBe(true);
        expect(check).toHaveBeenCalledTimes(2);
    });
});

describe('watchForNewBuild', () => {
    const page = Object.assign(new EventTarget(), {
        visibilityState: 'visible',
    });
    const becomeVisible = () =>
        page.dispatchEvent(new Event('visibilitychange'));

    beforeEach(() => {
        page.visibilityState = 'visible';
        vi.useFakeTimers();
        vi.stubGlobal('document', page);
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('checks when the tab becomes visible and reports a build once', async () => {
        const check = vi.fn(async () => true);
        const onNewBuild = vi.fn();
        watchForNewBuild(check, onNewBuild);

        becomeVisible();
        await vi.advanceTimersByTimeAsync(0);
        becomeVisible();
        await vi.advanceTimersByTimeAsync(VERSION_CHECK_INTERVAL_MS);

        expect(check).toHaveBeenCalledOnce();
        expect(onNewBuild).toHaveBeenCalledOnce();
    });

    it('checks by itself while the tab stays visible', async () => {
        const check = vi.fn(async () => false);
        const stop = watchForNewBuild(check, vi.fn());

        await vi.advanceTimersByTimeAsync(60_000);
        stop();

        expect(check).toHaveBeenCalledOnce();
    });

    it('stays quiet while the tab is hidden and after it is stopped', async () => {
        const check = vi.fn(async () => false);
        const stop = watchForNewBuild(check, vi.fn());

        page.visibilityState = 'hidden';
        becomeVisible();
        await vi.advanceTimersByTimeAsync(VERSION_CHECK_INTERVAL_MS);
        stop();
        page.visibilityState = 'visible';
        becomeVisible();
        await vi.advanceTimersByTimeAsync(VERSION_CHECK_INTERVAL_MS);

        expect(check).not.toHaveBeenCalled();
    });
});
