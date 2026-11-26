import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { DateTimeText } from '@/components/date-time-text';

const render = (value: string | null | undefined, className?: string) =>
    renderToStaticMarkup(createElement(DateTimeText, { value, className }));

describe('DateTimeText', () => {
    it('keeps the date and time in one left-to-right run', () => {
        const html = render('18-02-2026 10:00');

        expect(html).toContain('<bdi dir="ltr"');
        expect(html).toContain('tabular-nums');
        expect(html).toContain('18-02-2026 10:00</bdi>');
    });

    it('shows one muted dash when the value is missing', () => {
        for (const empty of [null, undefined, '']) {
            const html = render(empty);

            expect(html).toContain('—');
            expect(html).toContain('text-muted-foreground');
            expect(html).not.toContain('<bdi');
        }
    });

    it('passes an extra class to the value', () => {
        expect(render('18-02-2026 10:00', 'text-sm')).toContain('text-sm');
    });
});
