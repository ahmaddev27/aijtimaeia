import { describe, expect, it } from 'vitest';
import { clearedQuery, countActiveFilters } from '@/lib/filters';

describe('countActiveFilters', () => {
    it('counts the keys that carry a value', () => {
        expect(
            countActiveFilters({ status: 'pending', currency: 'USD' }),
        ).toBe(2);
    });

    it('skips empty values', () => {
        expect(
            countActiveFilters({
                status: '',
                from: undefined,
                to: null,
                list: [],
                governorate_id: 3,
            }),
        ).toBe(1);
    });

    it('does not count paging and sorting', () => {
        expect(
            countActiveFilters({
                page: 2,
                per_page: 50,
                sort: 'letter_date',
                dir: 'asc',
                status: 'pending',
            }),
        ).toBe(1);
    });

    it('counts a zero id', () => {
        expect(countActiveFilters({ governorate_id: 0 })).toBe(1);
    });
});

describe('clearedQuery', () => {
    it('keeps the sorting and the page size only', () => {
        expect(
            clearedQuery({
                status: 'pending',
                sort: 'letter_date',
                dir: 'desc',
                per_page: 25,
                page: 3,
            }),
        ).toEqual({ sort: 'letter_date', dir: 'desc', per_page: 25 });
    });

    it('returns an empty query when nothing is kept', () => {
        expect(clearedQuery({ status: 'pending' })).toEqual({});
    });
});
