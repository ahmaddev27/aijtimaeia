import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import type { VitePWAOptions } from 'vite-plugin-pwa';

const STATIC_FILES = [
    'offline.html',
    'offline.css',
    'offline.js',
    'icons/icon-192.png',
    'icons/icon-512.png',
    'icons/icon-maskable-512.png',
];

/** Content hash, so Workbox refetches a precached file only when it changed. */
export const contentRevision = (file: string, root = 'public'): string =>
    createHash('md5').update(readFileSync(`${root}/${file}`)).digest('hex');

export const staticEntries = (root = 'public') =>
    STATIC_FILES.map((file) => ({
        url: `/${file}`,
        revision: contentRevision(file, root),
    }));

/**
 * Static files only: the service worker precaches hashed build assets and the
 * offline shell. Pages, Inertia requests and data are never cached
 * (no runtimeCaching, no navigateFallback), so no personal data reaches Cache Storage.
 */
export const pwaOptions: Partial<VitePWAOptions> = {
    registerType: 'autoUpdate',
    injectRegister: false,
    // sw.js must sit at the site root to control the whole scope.
    outDir: 'public',
    filename: 'sw.js',
    manifestFilename: 'manifest.webmanifest',
    includeManifestIcons: false,
    manifest: {
        name: 'إدارة المساعدات الاجتماعية',
        short_name: 'المساعدات',
        description: 'نظام إدارة دراسات الحالة والمساعدات الاجتماعية',
        lang: 'ar',
        dir: 'rtl',
        display: 'standalone',
        start_url: '/',
        scope: '/',
        theme_color: '#095c34',
        background_color: '#ffffff',
        icons: [
            { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png' },
            { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png' },
            {
                src: '/icons/icon-maskable-512.png',
                sizes: '512x512',
                type: 'image/png',
                purpose: 'maskable',
            },
        ],
    },
    integration: {
        // The plugin precaches the manifest at the site root (/manifest.webmanifest, a 404:
        // it is served from /build/), which makes the whole service worker install fail.
        beforeBuildServiceWorker: (options) => {
            const workbox = options.workbox;
            workbox.additionalManifestEntries = (
                workbox.additionalManifestEntries ?? []
            ).filter(
                (entry) =>
                    typeof entry === 'string' ||
                    entry.url !== 'manifest.webmanifest',
            );
        },
    },
    workbox: {
        globDirectory: 'public/build',
        globPatterns: ['assets/**/*.{js,css,woff,woff2}'],
        modifyURLPrefix: { '': '/build/' },
        additionalManifestEntries: staticEntries(),
        runtimeCaching: [],
        navigateFallback: undefined,
        importScripts: ['/sw-offline.js'],
        cleanupOutdatedCaches: true,
        inlineWorkboxRuntime: true,
        skipWaiting: true,
        clientsClaim: true,
    },
};
