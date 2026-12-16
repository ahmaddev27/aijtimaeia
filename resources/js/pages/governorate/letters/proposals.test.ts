import { describe, expect, it } from 'vitest';
import {
    applyToEmpty,
    formatCents,
    incompleteIds,
    toCents,
    totalsByCurrency,
} from './proposals';

describe('proposals', () => {
    it('reads cents only from an amount above zero with at most two decimals', () => {
        expect(toCents('100')).toBe(10000);
        expect(toCents('200.5')).toBe(20050);
        expect(toCents('0')).toBeNull();
        expect(toCents('')).toBeNull();
        expect(toCents('10.123')).toBeNull();
        expect(toCents('abc')).toBeNull();
    });

    it('lists the requests that lack an amount or a currency', () => {
        const map = {
            1: { amount: '10', currency: 'ILS' },
            2: { amount: '10', currency: '' },
        };

        expect(incompleteIds([1, 2, 3], map)).toEqual([2, 3]);
    });

    it('fills only the empty fields and keeps what was typed', () => {
        const map = { 1: { amount: '5', currency: '' } };
        const next = applyToEmpty([1, 2], map, {
            amount: '9',
            currency: 'USD',
        });

        expect(next[1]).toEqual({ amount: '5', currency: 'USD' });
        expect(next[2]).toEqual({ amount: '9', currency: 'USD' });
    });

    it('totals per currency without mixing them', () => {
        const map = {
            1: { amount: '100', currency: 'ILS' },
            2: { amount: '200.50', currency: 'ILS' },
            3: { amount: '40', currency: 'USD' },
        };

        expect(totalsByCurrency([1, 2, 3], map)).toEqual({
            ILS: 30050,
            USD: 4000,
        });
        expect(formatCents(30050)).toBe('300.50');
        expect(formatCents(4000)).toBe('40');
    });
});
