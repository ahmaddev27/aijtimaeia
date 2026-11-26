import { describe, expect, it } from 'vitest';
import {
    ageInDays,
    formatMonth,
    isEmptySeries,
    monthNumber,
    niceMax,
    percentOf,
} from './dashboard-stats';

describe('dashboard stats helpers', () => {
    it('writes a month as mm-yyyy', () => {
        expect(formatMonth('2026-03')).toBe('03-2026');
        expect(monthNumber('2026-03')).toBe('03');
    });

    it('counts whole days since an instant and never goes negative', () => {
        const now = new Date('2026-03-15T10:00:00Z');

        expect(ageInDays('2026-03-10T09:00:00Z', now)).toBe(5);
        expect(ageInDays('2026-03-16T09:00:00Z', now)).toBe(0);
        expect(ageInDays(null, now)).toBeNull();
        expect(ageInDays('not a date', now)).toBeNull();
    });

    it('turns a value into a bounded percentage', () => {
        expect(percentOf(5, 20)).toBe(25);
        expect(percentOf(30, 20)).toBe(100);
        expect(percentOf(5, 0)).toBe(0);
    });

    it('rounds an axis maximum up to a round number', () => {
        expect(niceMax(0)).toBe(1);
        expect(niceMax(7)).toBe(10);
        expect(niceMax(130)).toBe(200);
        expect(niceMax(420)).toBe(500);
        expect(niceMax(1000)).toBe(1000);
    });

    it('recognises a series without data', () => {
        expect(isEmptySeries([0, 0])).toBe(true);
        expect(isEmptySeries([])).toBe(true);
        expect(isEmptySeries([0, 3])).toBe(false);
    });
});
