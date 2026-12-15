import { describe, expect, it } from 'vitest';
import {
    clampMonth,
    monthOf,
    monthOptions,
    sheetQuery,
    yearOptions,
} from './monthly-sheet-query';

const now = { year: 2026, month: 12 };

describe('monthly sheet query', () => {
    it('reads the year and month of a date', () => {
        expect(monthOf('2026-03-09')).toEqual({ year: 2026, month: 3 });
    });

    it('offers no future month in the current year', () => {
        const current = monthOptions(2026, { year: 2026, month: 3 });

        expect(current.map((option) => option.value)).toEqual(['1', '2', '3']);
        expect(monthOptions(2025, { year: 2026, month: 3 })).toHaveLength(12);
    });

    it('lists the years from this one back to 2000', () => {
        const years = yearOptions(now);

        expect(years[0].value).toBe('2026');
        expect(years.at(-1)?.value).toBe('2000');
    });

    it('pulls a later month back to the current one in the current year', () => {
        expect(clampMonth(2026, 12, { year: 2026, month: 5 })).toBe(5);
        expect(clampMonth(2025, 12, { year: 2026, month: 5 })).toBe(12);
    });

    it('sends the month as Y-m and only the filters that are set', () => {
        const choice = {
            year: 2026,
            month: 3,
            status: '',
            governorate: '',
            sender: '',
        };

        expect(sheetQuery(choice)).toEqual({ month: '2026-03' });
        expect(
            sheetQuery({ ...choice, status: 'disbursed', governorate: '4', sender: 'other' }),
        ).toEqual({
            month: '2026-03',
            status: 'disbursed',
            governorate_id: '4',
            sender: 'other',
        });
    });
});
