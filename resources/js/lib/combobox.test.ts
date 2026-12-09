import { describe, expect, it } from 'vitest';
import {
    buildListing,
    filterOptions,
    MAX_VISIBLE,
    moveActive,
    nextActive,
    resultsAnnouncement,
    truncationNotice,
} from '@/lib/combobox';

const options = [
    { value: '1', label: 'السهل' },
    { value: '2', label: 'شمال السهل' },
    { value: '3', label: 'بير سالم' },
    { value: '4', label: 'أبو إسماعيل' },
];

describe('filterOptions', () => {
    it('returns everything for an empty query', () => {
        expect(filterOptions(options, '  ')).toEqual(options);
    });

    it('matches inside the label and puts prefix matches first', () => {
        expect(filterOptions(options, 'السهل').map((o) => o.value)).toEqual([
            '1',
            '2',
        ]);
        expect(filterOptions(options, 'سالم').map((o) => o.value)).toEqual([
            '3',
        ]);
    });

    it('ignores letter variants and diacritics, as the server does', () => {
        expect(filterOptions(options, 'ابو اسماعيل')).toHaveLength(1);
        expect(filterOptions(options, 'السَّهْل')).toHaveLength(2);
        const names = [{ value: '9', label: 'أسامة' }];

        expect(filterOptions(names, 'اسامه')).toHaveLength(1);
    });

    it('returns nothing when no label matches', () => {
        expect(filterOptions(options, 'xyz')).toEqual([]);
    });
});

describe('buildListing', () => {
    const many = Array.from({ length: 250 }, (_, i) => ({
        value: String(i + 1),
        label: `مهمة ${i + 1}`,
    }));

    it('puts the empty choice first when nothing is typed', () => {
        const { items, total } = buildListing(options, '', 'الكل');

        expect(items[0]).toEqual({ value: '', label: 'الكل' });
        expect(total).toBe(4);
    });

    it('has no empty choice while searching', () => {
        expect(buildListing(options, 'السهل', 'الكل').items).toHaveLength(2);
    });

    it('cuts the list but still counts every match', () => {
        const { items, total } = buildListing(many, '', 'الكل');

        expect(items).toHaveLength(MAX_VISIBLE + 1);
        expect(total).toBe(250);
    });
});

describe('truncationNotice', () => {
    it('is silent while every match is shown', () => {
        expect(truncationNotice(MAX_VISIBLE)).toBeNull();
    });

    it('tells how many are shown of how many, and to type', () => {
        expect(truncationNotice(600)).toBe(
            'يُعرض أول 100 من 600، اكتب للتضييق',
        );
    });
});

describe('resultsAnnouncement', () => {
    it('says when nothing matches and how many do otherwise', () => {
        expect(resultsAnnouncement(0)).toBe('لا نتائج مطابقة');
        expect(resultsAnnouncement(3)).toContain('3 نتيجة');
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

describe('nextActive', () => {
    it('handles arrows, Home, End and paging', () => {
        expect(nextActive('ArrowDown', 1, 50)).toBe(2);
        expect(nextActive('ArrowUp', 0, 50)).toBe(0);
        expect(nextActive('Home', 30, 50)).toBe(0);
        expect(nextActive('End', 0, 50)).toBe(49);
        expect(nextActive('PageDown', 45, 50)).toBe(49);
        expect(nextActive('PageUp', 5, 50)).toBe(0);
        expect(nextActive('End', 0, 0)).toBe(0);
    });

    it('ignores other keys', () => {
        expect(nextActive('a', 1, 5)).toBeNull();
    });
});
