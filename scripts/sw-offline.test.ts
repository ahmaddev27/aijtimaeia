import { readFileSync } from 'node:fs';
import { describe, expect, it, vi } from 'vitest';

type FetchEvent = {
    request: { mode: string };
    respondWith: (response: Promise<Response>) => void;
};

function loadWorker(
    cache: Map<string, Response>,
    network: () => Promise<Response>,
) {
    let handler: (event: FetchEvent) => void = () => {};
    const self = {
        addEventListener: (_type: string, fn: typeof handler) => (handler = fn),
    };
    const caches = {
        match: async (url: string, options?: { ignoreSearch?: boolean }) => {
            for (const [key, value] of cache) {
                const bare = options?.ignoreSearch ? key.split('?')[0] : key;

                if (bare === url) {
                    return value;
                }
            }

            return undefined;
        },
    };
    new Function(
        'self',
        'caches',
        'fetch',
        readFileSync('public/sw-offline.js', 'utf8'),
    )(self, caches, network);

    return handler;
}

async function navigate(
    handler: (event: FetchEvent) => void,
    mode = 'navigate',
) {
    const respondWith = vi.fn();
    handler({ request: { mode }, respondWith });

    return respondWith.mock.calls[0]?.[0] as Promise<Response> | undefined;
}

const offline = () => Promise.reject(new Error('offline'));

describe('sw-offline.js', () => {
    it('serves the precached offline page keyed with a Workbox revision', async () => {
        const cache = new Map([
            ['/offline.html?__WB_REVISION__=1', new Response('page')],
        ]);
        const response = await (await navigate(loadWorker(cache, offline)))!;

        expect(await response.text()).toBe('page');
    });

    it('falls back to a 503 response when the offline page is missing', async () => {
        const response = await (await navigate(
            loadWorker(new Map(), offline),
        ))!;

        expect(response.status).toBe(503);
    });

    it('does not intercept non-navigation requests', async () => {
        const handler = loadWorker(new Map(), offline);

        expect(await navigate(handler, 'cors')).toBeUndefined();
    });

    it('never writes to Cache Storage', () => {
        const source = readFileSync('public/sw-offline.js', 'utf8');

        expect(source).not.toMatch(/caches\.open|cache\.put|cache\.add/);
    });
});
