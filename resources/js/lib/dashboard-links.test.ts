import { describe, expect, it } from 'vitest';
import { monthPeriod as periodIn } from './dashboard-links';

const monthPeriod = (instant: string) =>
    periodIn(instant, 'Europe/Bucharest');

describe('monthPeriod', () => {
    it('returns the first and last day of the month in the business zone', () => {
        expect(monthPeriod('2026-03-15T10:00:00+00:00')).toEqual({
            date_from: '2026-03-01',
            date_to: '2026-03-31',
        });
    });

    it('moves to the next month two hours before UTC midnight', () => {
        expect(monthPeriod('2026-02-28T22:30:00+00:00').date_from).toBe(
            '2026-03-01',
        );
        expect(monthPeriod('2026-02-28T21:30:00+00:00').date_to).toBe(
            '2026-02-28',
        );
    });

    it('knows a leap February and the end of the year', () => {
        expect(monthPeriod('2028-02-10T10:00:00+00:00').date_to).toBe(
            '2028-02-29',
        );
        expect(monthPeriod('2026-12-31T10:00:00+00:00').date_to).toBe(
            '2026-12-31',
        );
    });

    it('falls back to the current month for an unreadable instant', () => {
        expect(monthPeriod('not a date').date_from).toMatch(
            /^\d{4}-\d{2}-01$/,
        );
    });
});
