import { describe, expect, it } from 'vitest';
import { filterOptions, moveActive, normalizeSearch } from '@/lib/combobox';

const options = [
    { value: '1', label: 'غزة' },
    { value: '2', label: 'شمال غزة' },
    { value: '3', label: 'خان يونس' },
    { value: '4', label: 'أبو إسماعيل' },
];

describe('normalizeSearch', () => {
    it('unifies Arabic letter variants and drops diacritics', () => {
        expect(normalizeSearch('إسماعيل')).toBe(normalizeSearch('اسماعيل'));
        expect(normalizeSearch('مدرسة')).toBe(normalizeSearch('مدرسه'));
        expect(normalizeSearch('غَزَّة')).toBe('غزه');
    });
});

describe('filterOptions', () => {
    it('returns everything for an empty query', () => {
        expect(filterOptions(options, '  ')).toEqual(options);
    });

    it('matches inside the label and puts prefix matches first', () => {
        expect(filterOptions(options, 'غزة').map((o) => o.value)).toEqual([
            '1',
            '2',
        ]);
        expect(filterOptions(options, 'يونس').map((o) => o.value)).toEqual([
            '3',
        ]);
    });

    it('ignores letter variants', () => {
        expect(filterOptions(options, 'ابو اسماعيل')).toHaveLength(1);
    });

    it('returns nothing when no label matches', () => {
        expect(filterOptions(options, 'xyz')).toEqual([]);
    });
});

describe('moveActive', () => {
    it('stays inside the list', () => {
        expect(moveActive(0, -1, 3)).toBe(0);
        expect(moveActive(2, 1, 3)).toBe(2);
        expect(moveActive(0, 1, 3)).toBe(1);
        expect(moveActive(0, 1, 0)).toBe(0);
    });
});
