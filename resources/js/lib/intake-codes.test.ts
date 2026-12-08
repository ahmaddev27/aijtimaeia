import { describe, expect, it } from 'vitest';
import {
    isCompleteCode,
    joinCodes,
    maxGeneratable,
    parseCount,
    searchableCode,
    usagePercent,
} from '@/lib/intake-codes';

describe('intake codes', () => {
    it('accepts exactly the digits the server asks for, leading zeros included', () => {
        expect(isCompleteCode('00421700', 8)).toBe(true);
        expect(isCompleteCode('0042170', 8)).toBe(false);
        expect(isCompleteCode('004217000', 8)).toBe(false);
        expect(isCompleteCode('00421700', 10)).toBe(true);
        expect(isCompleteCode('0042170', 10)).toBe(false);
        expect(isCompleteCode('00421700123', 10)).toBe(false);
        expect(isCompleteCode('0042170a', 8)).toBe(false);
        expect(isCompleteCode('0042170012', 10)).toBe(true);
    });

    it('searches only a complete number', () => {
        expect(searchableCode('12345678', 8)).toBe('12345678');
        expect(searchableCode('1234', 8)).toBeNull();
        expect(searchableCode('', 8)).toBeNull();
    });

    it('joins numbers one per line', () => {
        expect(joinCodes(['00000001', '00000002'])).toBe('00000001\n00000002');
    });

    it('parses a count and refuses zero or text', () => {
        expect(parseCount('12')).toBe(12);
        expect(parseCount('0')).toBeNull();
        expect(parseCount('')).toBeNull();
        expect(parseCount('x')).toBeNull();
    });

    it('caps generation by the allowance and the server limit', () => {
        expect(maxGeneratable(10, 500)).toBe(10);
        expect(maxGeneratable(900, 500)).toBe(500);
        expect(maxGeneratable(-3, 500)).toBe(0);
        expect(maxGeneratable(null, 500)).toBe(500);
    });

    it('shows usage as a whole percent that never passes 100', () => {
        expect(usagePercent(0, 0)).toBe(0);
        expect(usagePercent(1, 3)).toBe(33);
        expect(usagePercent(5, 5)).toBe(100);
        expect(usagePercent(9, 5)).toBe(100);
    });
});
