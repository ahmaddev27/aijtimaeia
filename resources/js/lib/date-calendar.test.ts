import { describe, expect, it } from 'vitest';
import { dateToIso, isoToDate, rangePresets } from '@/lib/date-calendar';

describe('isoToDate and dateToIso', () => {
    it('round-trips a Y-m-d through the local day', () => {
        expect(dateToIso(isoToDate('2026-02-28') as Date)).toBe('2026-02-28');
    });

    it('refuses anything but a Y-m-d', () => {
        expect(isoToDate('')).toBeUndefined();
        expect(isoToDate('28-02-2026')).toBeUndefined();
        expect(isoToDate(null)).toBeUndefined();
    });
});

describe('rangePresets', () => {
    const byKey = (today: string) =>
        Object.fromEntries(
            rangePresets(today).map((p) => [p.key, [p.from, p.to]]),
        );

    it('computes the five periods from today', () => {
        expect(byKey('2026-11-20')).toEqual({
            today: ['2026-11-20', '2026-11-20'],
            last7: ['2026-11-14', '2026-11-20'],
            thisMonth: ['2026-11-01', '2026-11-30'],
            lastMonth: ['2026-10-01', '2026-10-31'],
            thisYear: ['2026-01-01', '2026-12-31'],
        });
    });

    it('crosses the year boundary and handles a leap February', () => {
        const january = byKey('2026-01-03');

        expect(january.last7).toEqual(['2025-12-28', '2026-01-03']);
        expect(january.lastMonth).toEqual(['2025-12-01', '2025-12-31']);
        expect(byKey('2028-03-10').lastMonth).toEqual([
            '2028-02-01',
            '2028-02-29',
        ]);
    });
});
