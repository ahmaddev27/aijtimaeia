import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';
import { pwaOptions } from './pwa.config';

const VENDOR_CHUNKS: [string, string[]][] = [
    // Before 'vendor', which would otherwise take the popover with the other Radix packages
    // into the initial JS. Only the pages with a date field load this chunk.
    [
        'calendar',
        ['/react-day-picker/', '/date-fns/', '/@radix-ui/react-popover/'],
    ],
    [
        'vendor',
        [
            '/react/',
            '/react-dom/',
            '/scheduler/',
            '/@inertiajs/',
            '/@radix-ui/',
            // Runtime helpers of Radix, Inertia and its HTTP client. Left alone, each one became its own
            // file of about 1 KB that the phone had to request separately before the first paint.
            '/@floating-ui/',
            '/aria-hidden/',
            '/get-nonce/',
            '/react-remove-scroll/',
            '/react-remove-scroll-bar/',
            '/react-style-singleton/',
            '/use-callback-ref/',
            '/use-sidecar/',
            '/tslib/',
            '/axios/',
            '/lodash-es/',
        ],
    ],
    ['icons', ['/lucide-react/']],
    ['tables', ['/@tanstack/']],
];

/**
 * Libraries that rarely change get their own files, so a deploy does not make phones
 * download React, Radix and Inertia again. Tables stay apart because only some pages need them.
 */
function vendorChunk(id: string): string | undefined {
    const path = id.replaceAll('\\', '/');

    if (!path.includes('/node_modules/')) {
        return undefined;
    }

    return VENDOR_CHUNKS.find(([, packages]) =>
        packages.some((name) => path.includes(`/node_modules${name}`)),
    )?.[0];
}

export default defineConfig(({ isSsrBuild }) => ({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.tsx',
                'resources/js/intake.tsx',
            ],
            ssr: 'resources/js/ssr.tsx',
            refresh: true,
        }),
        react({
            babel: {
                plugins: ['babel-plugin-react-compiler'],
            },
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        VitePWA(pwaOptions),
    ],
    esbuild: {
        jsx: 'automatic',
    },
    build: {
        rollupOptions: {
            output: {
                manualChunks: isSsrBuild ? undefined : vendorChunk,
                // Tiny shared chunks cost a request each (6 at a time over HTTP/1.1), so they are folded
                // into a neighbour that loads with them.
                experimentalMinChunkSize: isSsrBuild ? undefined : 10_000,
            },
        },
    },
}));
