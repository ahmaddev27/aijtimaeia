import { describe, expect, it } from 'vitest';
import {
    fromSelectId,
    fromSelectValue,
    toOptions,
    toSelectValue,
} from '@/lib/select-value';

describe('select values', () => {
    it('turns no selection into an empty string and back into null', () => {
        expect(toSelectValue(null)).toBe('');
        expect(toSelectValue(undefined)).toBe('');
        expect(toSelectValue(0)).toBe('0');
        expect(fromSelectValue('')).toBeNull();
        expect(fromSelectValue('x')).toBe('x');
    });

    it('turns an id string into a number or null', () => {
        expect(fromSelectId('')).toBeNull();
        expect(fromSelectId('12')).toBe(12);
    });

    it('builds options from id and name rows', () => {
        expect(toOptions([{ id: 3, name: 'السهل' }])).toEqual([
            { value: '3', label: 'السهل' },
        ]);
    });
});
