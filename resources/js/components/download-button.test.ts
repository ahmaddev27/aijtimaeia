import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { DOWNLOAD_BUSY_MS, DownloadButton } from '@/components/download-button';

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
