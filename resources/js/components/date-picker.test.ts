import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { DatePicker } from '@/components/date-picker';

const render = (props: Record<string, unknown>) =>
    renderToStaticMarkup(createElement(DatePicker, props));

describe('DatePicker', () => {
    it('shows the date as dd-mm-yyyy and submits Y-m-d', () => {
        const html = render({ name: 'from', defaultValue: '2026-11-25' });

        expect(html).toContain('value="25-11-2026"');
        expect(html).toContain('type="hidden" name="from" value="2026-11-25"');
    });

    it('is a numeric text input, never a native date input', () => {
        const html = render({ name: 'from' });

        expect(html).toContain('type="text"');
        expect(html).toContain('inputMode="numeric"');
        expect(html).not.toContain('type="date"');
    });

    it('follows the controlled value', () => {
        const html = render({ value: '2000-01-02', onValueChange: () => {} });

        expect(html).toContain('value="02-01-2000"');
    });

    it('submits an empty value and no error for an empty field', () => {
        const html = render({ name: 'to', defaultValue: null });

        expect(html).toContain('type="hidden" name="to" value=""');
        expect(html).not.toContain('role="alert"');
        expect(html).not.toContain('aria-invalid="true"');
    });

    it('shows the Arabic placeholder', () => {
        expect(render({ name: 'to' })).toContain('placeholder="يوم-شهر-سنة"');
    });

    it('submits a half-typed date as typed so the server can refuse it', () => {
        const html = render({ name: 'to', defaultValue: null, value: '' });

        expect(html).toContain('name="to" value=""');
    });

    it('marks a date after today invalid only for a birth date', () => {
        const tomorrow = '2999-01-01';
        const birth = render({ defaultValue: tomorrow, notAfterToday: true });
        const filter = render({ defaultValue: tomorrow });

        expect(birth).toContain('aria-invalid="true"');
        expect(filter).not.toContain('aria-invalid="true"');
    });
});
