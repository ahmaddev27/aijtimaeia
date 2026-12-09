// @vitest-environment jsdom
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    DOWNLOAD_BUSY_MS,
    DownloadButton,
    isTouchDevice,
} from '@/components/download-button';

describe('DownloadButton', () => {
    it('renders an idle button that is not a link', () => {
        const html = renderToStaticMarkup(
            createElement(DownloadButton, { href: '/x' }, 'تحميل'),
        );

        expect(html).toContain('<button');
        expect(html).toContain('type="button"');
        expect(html).toContain('تحميل');
        expect(html).not.toContain('aria-busy');
        expect(html).not.toContain('disabled=""');
    });

    it('releases the button after a short fallback period', () => {
        expect(DOWNLOAD_BUSY_MS).toBeGreaterThan(0);
        expect(DOWNLOAD_BUSY_MS).toBeLessThanOrEqual(10000);
    });
});

describe('isTouchDevice', () => {
    afterEach(() => vi.unstubAllGlobals());

    const pointers = (fine: boolean) =>
        vi.stubGlobal(
            'matchMedia',
            vi.fn((query: string) => ({
                matches: query === '(any-pointer: fine)' ? fine : false,
            })),
        );

    it('is true when no pointer is fine (a phone or tablet)', () => {
        pointers(false);

        expect(isTouchDevice()).toBe(true);
    });

    it('is false with a mouse or trackpad, also on a touch laptop', () => {
        pointers(true);

        expect(isTouchDevice()).toBe(false);
    });

    it('is false when the browser cannot answer', () => {
        vi.stubGlobal('matchMedia', undefined);

        expect(isTouchDevice()).toBe(false);
    });
});
