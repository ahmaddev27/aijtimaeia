import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { VERSION_CHECK_INTERVAL_MS } from './app-version';
import { DISMISSALS_KEY } from './pwa-dismissals';
import type * as PwaStatus from './pwa-status';

type Store = typeof PwaStatus;

const RUNNING = 'http://localhost/build/assets/app-old111.js';
const DAY = 24 * 60 * 60_000;

let time: number;
let stored: Map<string, string>;
let standalone: boolean;
let target: EventTarget;
let page: EventTarget & { visibilityState: string };
let stop: (() => void) | undefined;

function installEvent(outcome: 'accepted' | 'dismissed' = 'accepted') {
    return Object.assign(
        new Event('beforeinstallprompt', { cancelable: true }),
        {
            prompt: vi.fn(async () => {}),
            userChoice: Promise.resolve({ outcome }),
        },
    );
}

/** A fresh module, as after a reload: only what was written to storage survives. */
async function start(
    options: Partial<Parameters<Store['startPwaStatus']>[0]> = {},
): Promise<Store> {
    stop?.();
    vi.resetModules();
    const store = await import('./pwa-status');
    stop = store.startPwaStatus({
        entryUrl: null,
        now: () => time,
        ...options,
    });

    return store;
}

const action = (store: Store) =>
    store.widgetState(store.getPwaSnapshot(), time);

beforeEach(() => {
    time = 1_000;
    stored = new Map();
    standalone = false;
    target = new EventTarget();
    page = Object.assign(new EventTarget(), { visibilityState: 'visible' });
    vi.stubGlobal('window', {
        addEventListener: target.addEventListener.bind(target),
        removeEventListener: target.removeEventListener.bind(target),
        matchMedia: () => ({ matches: standalone }),
        localStorage: {
            getItem: (key: string) => stored.get(key) ?? null,
            setItem: (key: string, value: string) => stored.set(key, value),
        },
    });
    vi.stubGlobal('document', page);
    vi.stubGlobal('navigator', { userAgent: 'desktop', maxTouchPoints: 0 });
});

afterEach(() => {
    stop?.();
    stop = undefined;
    vi.unstubAllGlobals();
});

describe('install offer', () => {
    it('captures the event before anything subscribes and holds the browser banner', async () => {
        const store = await start();
        const event = installEvent();

        target.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
        expect(action(store)).toBe('install');
    });

    it('prompts once and drops the event after an accept', async () => {
        const store = await start();
        const event = installEvent();
        target.dispatchEvent(event);

        await store.promptInstall();
        await store.promptInstall();

        expect(event.prompt).toHaveBeenCalledOnce();
        expect(action(store)).toBeNull();
        expect(store.getPwaSnapshot().installSnoozedUntil).toBe(0);
    });

    it('snoozes the offer when the browser prompt is dismissed', async () => {
        const store = await start();
        target.dispatchEvent(installEvent('dismissed'));

        await store.promptInstall();

        expect(store.getPwaSnapshot().installSnoozedUntil).toBe(
            time + store.INSTALL_SNOOZE_MS,
        );
    });

    it('survives a prompt the browser refuses', async () => {
        const store = await start();
        const event = installEvent();
        event.prompt.mockRejectedValue(new Error('not allowed'));
        target.dispatchEvent(event);

        await expect(store.promptInstall()).resolves.toBeUndefined();
    });

    it('stays quiet for 14 days after «لاحقاً», also after a reload, then returns', async () => {
        const first = await start();
        first.snoozeInstall();

        const store = await start();
        target.dispatchEvent(installEvent());

        time += 14 * DAY - 1;
        expect(action(store)).toBeNull();
        expect(store.availableAction(store.getPwaSnapshot())).toBe('install');

        time += 1;
        expect(action(store)).toBe('install');
    });

    it('is hidden once the app is installed', async () => {
        const store = await start();
        target.dispatchEvent(installEvent());
        store.openPwaDialog('install');

        target.dispatchEvent(new Event('appinstalled'));

        expect(action(store)).toBeNull();
        expect(store.getPwaSnapshot()).toMatchObject({
            installed: true,
            dialog: null,
        });
    });

    it('is hidden in standalone display', async () => {
        standalone = true;
        const store = await start();
        target.dispatchEvent(installEvent());

        expect(action(store)).toBeNull();
        expect(store.availableAction(store.getPwaSnapshot())).toBeNull();
    });
});

describe('after it is stopped', () => {
    it('no longer listens for the install event', async () => {
        const store = await start();
        stop?.();
        const event = installEvent();

        target.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(false);
        expect(action(store)).toBeNull();
    });
});

describe('iOS hint', () => {
    beforeEach(() => {
        vi.stubGlobal('navigator', { userAgent: 'iPhone', maxTouchPoints: 5 });
    });

    it('is acknowledged for good', async () => {
        const first = await start();
        expect(action(first)).toBe('ios');
        first.acknowledgeIosHint();

        const store = await start();

        expect(action(store)).toBeNull();
        expect(store.availableAction(store.getPwaSnapshot())).toBe('ios');
    });

    it('is hidden in standalone display', async () => {
        standalone = true;

        expect(action(await start())).toBeNull();
    });
});

describe('storage', () => {
    it.each(['{not json', 'null', '"text"', '{"iosHintSeen":"yes"}'])(
        'falls back to the defaults on %s',
        async (raw) => {
            stored.set(DISMISSALS_KEY, raw);
            const store = await start();

            expect(store.getPwaSnapshot()).toMatchObject({
                installSnoozedUntil: 0,
                iosHintSeen: false,
                installAnnounced: false,
            });
        },
    );

    it('keeps working when storage throws', async () => {
        const blocked = () => {
            throw new Error('private mode');
        };
        Object.assign(window, {
            localStorage: { getItem: blocked, setItem: blocked },
        });
        const store = await start();
        target.dispatchEvent(installEvent());

        store.snoozeInstall();

        expect(action(store)).toBeNull();
    });

    it('keeps what another tab stored meanwhile', async () => {
        const store = await start();
        stored.set(DISMISSALS_KEY, JSON.stringify({ installSnoozedUntil: 5 }));

        store.markAnnounced('install');

        expect(JSON.parse(stored.get(DISMISSALS_KEY) ?? '')).toMatchObject({
            installSnoozedUntil: 5,
            installAnnounced: true,
        });
    });

    it('holds flags and timestamps only', async () => {
        const store = await start();

        store.snoozeInstall();

        expect(JSON.parse(stored.get(DISMISSALS_KEY) ?? '')).toEqual({
            installSnoozedUntil: time + store.INSTALL_SNOOZE_MS,
            iosHintSeen: false,
            installAnnounced: false,
        });
    });
});

describe('update', () => {
    const newBuild = vi.fn<typeof fetch>(
        async () =>
            new Response(
                JSON.stringify({
                    'resources/js/app.tsx': { file: 'assets/app-new222.js' },
                }),
            ),
    );

    async function startWithNewBuild(reload = vi.fn()) {
        const store = await start({
            entryUrl: RUNNING,
            fetcher: newBuild,
            reload,
        });
        page.dispatchEvent(new Event('visibilitychange'));
        await vi.waitFor(() =>
            expect(store.getPwaSnapshot().updateAvailable).toBe(true),
        );

        return store;
    }

    it('asks the server at most once per interval', async () => {
        const fetcher = vi.fn<typeof fetch>(async () => new Response('{}'));
        await start({ entryUrl: RUNNING, fetcher });
        const becomeVisible = () =>
            page.dispatchEvent(new Event('visibilitychange'));

        becomeVisible();
        becomeVisible();
        expect(fetcher).toHaveBeenCalledOnce();

        time += VERSION_CHECK_INTERVAL_MS;
        becomeVisible();
        expect(fetcher).toHaveBeenCalledTimes(2);
    });

    it('wins over the install offer', async () => {
        const store = await startWithNewBuild();
        target.dispatchEvent(installEvent());

        expect(action(store)).toBe('update');
    });

    it('reloads only when the update button asks for it', async () => {
        const reload = vi.fn();
        const store = await startWithNewBuild(reload);
        store.openPwaDialog('update');
        store.dismissUpdate();

        expect(reload).not.toHaveBeenCalled();

        store.applyUpdate();

        expect(reload).toHaveBeenCalledOnce();
    });

    it('keeps the header entry after «لاحقاً» but owes no notice', async () => {
        const store = await startWithNewBuild();

        store.dismissUpdate();

        expect(action(store)).toBe('update');
        expect(store.pendingNotice(store.getPwaSnapshot(), time)).toBeNull();
    });
});

describe('notice', () => {
    it('is owed once per device for the install offer', async () => {
        const first = await start();
        target.dispatchEvent(installEvent());
        expect(first.pendingNotice(first.getPwaSnapshot(), time)).toBe(
            'install',
        );
        first.markAnnounced('install');

        const store = await start();
        target.dispatchEvent(installEvent());

        expect(action(store)).toBe('install');
        expect(store.pendingNotice(store.getPwaSnapshot(), time)).toBeNull();
    });

    it('is hidden in the server snapshot', async () => {
        const store = await start();
        target.dispatchEvent(installEvent());

        expect(
            store.widgetState(store.getServerPwaSnapshot(), time),
        ).toBeNull();
    });
});
