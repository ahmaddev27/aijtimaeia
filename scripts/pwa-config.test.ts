import { existsSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { contentRevision, pwaOptions } from '../pwa.config';

describe('workbox config', () => {
    const workbox = pwaOptions.workbox!;

    it('caches nothing at runtime (pages, Inertia and data are NetworkOnly)', () => {
        expect(workbox.runtimeCaching ?? []).toEqual([]);
    });

    it('keeps the worker lifecycle and leaves registration to the app', () => {
        // The update prompt compares builds and reloads on a press only; changing these changes what a tab sees.
        expect(pwaOptions.registerType).toBe('autoUpdate');
        expect(pwaOptions.injectRegister).toBe(false);
        expect(workbox.skipWaiting).toBe(true);
        expect(workbox.clientsClaim).toBe(true);
    });

    it('never falls back to a cached page for navigations', () => {
        expect(workbox.navigateFallback).toBeUndefined();
    });

    it('precaches only static files', () => {
        for (const pattern of workbox.globPatterns ?? []) {
            expect(pattern).not.toMatch(/html|json/);
        }

        const urls = (workbox.additionalManifestEntries ?? []).map((entry) =>
            typeof entry === 'string' ? entry : entry.url,
        );

        for (const url of urls) {
            expect(url).toMatch(/\.(html|css|js|png)$/);
        }
    });

    it('declares an Arabic RTL standalone manifest with a maskable icon', () => {
        const manifest = pwaOptions.manifest as Record<string, unknown>;
        expect(manifest).toMatchObject({
            lang: 'ar',
            dir: 'rtl',
            display: 'standalone',
        });
        const icons = manifest.icons as { sizes: string; purpose?: string }[];
        expect(icons.map((icon) => icon.sizes)).toEqual(
            expect.arrayContaining(['192x192', '512x512']),
        );
        expect(icons.some((icon) => icon.purpose === 'maskable')).toBe(true);
    });

    it('keeps a built service worker free of runtime routes', () => {
        if (!existsSync('public/sw.js')) {
            // The worker only exists after a build (CI runs tests before it).
            return;
        }

        const sw = readFileSync('public/sw.js', 'utf8');
        const urls = [...sw.matchAll(/url:"([^"]+)"/g)].map((m) => m[1]);
        expect(urls.length).toBeGreaterThan(0);

        for (const url of urls) {
            expect(url).toMatch(
                /^(\/build\/assets\/.+\.(js|css|woff2?)|\/offline\.(html|css|js)|\/icons\/icon-[\w-]+\.png)$/,
            );
        }

        expect(sw).not.toContain('NavigationRoute');
        expect(sw).not.toMatch(/StaleWhileRevalidate|NetworkFirst|CacheFirst/);
    });

    it('does not precache the manifest at a root URL that does not exist', async () => {
        const options = {
            workbox: {
                additionalManifestEntries: [
                    { url: 'manifest.webmanifest', revision: 'x' },
                    { url: '/offline.html', revision: '1' },
                ],
            },
        };
        await pwaOptions.integration!.beforeBuildServiceWorker!(
            options as never,
        );

        expect(options.workbox.additionalManifestEntries).toEqual([
            { url: '/offline.html', revision: '1' },
        ]);
    });

    it('precaches no root-relative manifest in the built service worker', () => {
        if (!existsSync('public/sw.js')) {
            return;
        }

        expect(readFileSync('public/sw.js', 'utf8')).not.toContain(
            'url:"manifest.webmanifest"',
        );
    });

    it('changes a precache revision when the file content changes', () => {
        const root = mkdtempSync(join(tmpdir(), 'pwa-'));
        writeFileSync(join(root, 'a.txt'), 'one');
        const before = contentRevision('a.txt', root);
        writeFileSync(join(root, 'a.txt'), 'two');

        expect(contentRevision('a.txt', root)).not.toBe(before);
        expect(contentRevision('a.txt', root)).toBe(
            contentRevision('a.txt', root),
        );
    });

    it('precaches the static files with content-based revisions', () => {
        const entries = workbox.additionalManifestEntries as {
            url: string;
            revision: string;
        }[];

        expect(entries.length).toBeGreaterThan(0);

        for (const entry of entries) {
            expect(entry.revision).toMatch(/^[0-9a-f]{32}$/);
        }
    });
});
