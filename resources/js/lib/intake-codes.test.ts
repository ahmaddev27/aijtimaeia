import { describe, expect, it } from 'vitest';
import {
    isCompleteCode,
    joinCodes,
    maxGeneratable,
    parseCount,
    searchableCode,
} from '@/lib/intake-codes';

describe('intake codes', () => {
    it('accepts exactly six digits, leading zeros included', () => {
        expect(isCompleteCode('004217')).toBe(true);
        expect(isCompleteCode('00421')).toBe(false);
        expect(isCompleteCode('0042170')).toBe(false);
        expect(isCompleteCode('00421a')).toBe(false);
    });

    it('searches only a complete number', () => {
        expect(searchableCode('123456')).toBe('123456');
        expect(searchableCode('1234')).toBeNull();
        expect(searchableCode('')).toBeNull();
    });

    it('joins numbers one per line', () => {
        expect(joinCodes(['000001', '000002'])).toBe('000001\n000002');
    });

    it('parses a count and refuses zero or text', () => {
        expect(parseCount('12')).toBe(12);
        expect(parseCount('0')).toBeNull();
        expect(parseCount('')).toBeNull();
        expect(parseCount('x')).toBeNull();
    });

    it('caps generation by the remaining quota and the server limit', () => {
        expect(maxGeneratable(10, 500)).toBe(10);
        expect(maxGeneratable(900, 500)).toBe(500);
        expect(maxGeneratable(-3, 500)).toBe(0);
    });
});
