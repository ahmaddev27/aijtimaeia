import { existsSync, readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { pwaOptions } from '../pwa.config';

const STATIC_FILE = /\.(js|css|woff2?|png|svg|ico)$/;

describe('workbox config', () => {
    const workbox = pwaOptions.workbox!;

    it('caches nothing at runtime (pages, Inertia and data are NetworkOnly)', () => {
        for (const route of workbox.runtimeCaching ?? []) {
            expect(String(route.urlPattern)).toMatch(STATIC_FILE);
        }

        expect(workbox.runtimeCaching ?? []).toEqual([]);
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
            return;
        }

        const sw = readFileSync('public/sw.js', 'utf8');
        expect(sw).not.toContain('NavigationRoute');
        expect(sw).not.toMatch(/StaleWhileRevalidate|NetworkFirst|CacheFirst/);
    });
});
