import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { StatusBadge } from '@/components/status-badge';

const render = (status: string, label: string) =>
    renderToStaticMarkup(createElement(StatusBadge, { status, label }));

describe('StatusBadge', () => {
    it('is amber while pending', () => {
        const html = render('pending', 'قيد الانتظار');

        expect(html).toContain('bg-amber-50');
        expect(html).toContain('قيد الانتظار');
    });

    it('is green once disbursed', () => {
        expect(render('disbursed', 'تم الصرف')).toContain('bg-green-50');
    });

    it('is red when rejected', () => {
        expect(render('rejected', 'مرفوضة')).toContain('bg-red-50');
    });

    it('falls back to the pending look for an unknown status', () => {
        expect(render('other', 'x')).toContain('bg-amber-50');
    });
});
