import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { columnCell } from '@/components/persons/cell-value';

const render = (key: string, value: unknown) =>
    renderToStaticMarkup(createElement('span', null, columnCell(key, value)));

describe('columnCell', () => {
    it('isolates IDs, phones and dates from the RTL text', () => {
        expect(render('national_id', '000000000')).toContain('dir="ltr"');
        expect(render('phone_primary', '000-0000')).toContain('dir="ltr"');
        expect(render('birth_date', '01-01-1990')).toContain('tabular-nums');
    });

    it('leaves the other columns as plain text', () => {
        expect(render('governorate', 'السهل')).not.toContain('dir="ltr"');
    });

    it('shows a dash for an empty value, not an isolated one', () => {
        expect(render('national_id', null)).toBe('<span>—</span>');
    });
});
