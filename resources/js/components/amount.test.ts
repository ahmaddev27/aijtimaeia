import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { Amount } from '@/components/amount';

describe('Amount', () => {
    it('shows the number isolated, then the Arabic currency name', () => {
        const html = renderToStaticMarkup(
            createElement(Amount, { amount: '109.00', currency: 'شيكل' }),
        );

        expect(html).toContain(
            '<bdi dir="ltr" class="tabular-nums">109.00</bdi>',
        );
        expect(html.indexOf('109.00')).toBeLessThan(html.indexOf('شيكل'));
        expect(html).toContain('text-muted-foreground');
    });

    it('shows a dash while there is no amount', () => {
        const html = renderToStaticMarkup(
            createElement(Amount, { amount: null, currency: null }),
        );

        expect(html).toBe('<span>—</span>');
    });
});
