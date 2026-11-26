import { describe, expect, it } from 'vitest';
import type { SearchState } from '@/lib/persons';
import {
    buildParams,
    exportParams,
    nextSort,
    numberFilter,
    personLink,
    stringFilter,
    withFilter,
    withReset,
} from '@/lib/persons';

const base: SearchState = {
    q: '',
    filters: {},
    sort: 'full_name',
    dir: 'asc',
    page: 1,
    perPage: 25,
};

describe('buildParams', () => {
    it('leaves defaults and empty text out of the URL', () => {
        expect(buildParams({ ...base, q: '   ' })).toEqual({});
    });

    it('keeps the text, filters, sort, page and page size', () => {
        const params = buildParams({
            ...base,
            q: ' نص ',
            filters: { governorate_id: 3 },
            sort: 'national_id',
            dir: 'desc',
            page: 4,
            perPage: 100,
        });

        expect(params).toEqual({
            q: 'نص',
            governorate_id: 3,
            sort: 'national_id',
            dir: 'desc',
            page: 4,
            per_page: 100,
        });
    });
});

describe('state changes', () => {
    it('goes back to page 1 when the query changes', () => {
        expect(withReset({ ...base, page: 5 }, { q: 'x' }).page).toBe(1);
    });

    it('keeps an explicit page', () => {
        expect(withReset(base, { page: 3 }).page).toBe(3);
    });

    it('flips the direction on the same column and resets on a new one', () => {
        expect(
            nextSort({ sort: 'full_name', dir: 'asc' }, 'full_name'),
        ).toEqual({ sort: 'full_name', dir: 'desc' });
        expect(
            nextSort({ sort: 'full_name', dir: 'desc' }, 'national_id'),
        ).toEqual({ sort: 'national_id', dir: 'asc' });
    });
});

describe('withFilter', () => {
    it('drops the children when the governorate changes', () => {
        const next = withFilter(
            { governorate_id: 1, sector_id: 2, region_id: 3, gender: 'male' },
            'governorate_id',
            4,
        );

        expect(next).toEqual({ governorate_id: 4, gender: 'male' });
    });

    it('removes a filter set to empty or false', () => {
        expect(
            withFilter({ sector_id: 2, region_id: 3 }, 'sector_id', null),
        ).toEqual({});
        expect(
            withFilter({ is_leadership: true }, 'is_leadership', false),
        ).toEqual({});
    });
});

describe('personLink', () => {
    it('points at the details page and prefetches on hover', () => {
        expect(personLink(42)).toEqual({
            href: '/persons/42',
            prefetch: 'hover',
        });
    });
});

describe('exportParams', () => {
    it('keeps the text and filters but not the sort, page or page size', () => {
        const params = exportParams({
            ...base,
            q: ' نص ',
            filters: { governorate_id: 3 },
            sort: 'national_id',
            dir: 'desc',
            page: 4,
            perPage: 100,
        });

        expect(params).toEqual({ q: 'نص', governorate_id: 3 });
    });
});

describe('numberFilter and stringFilter', () => {
    it('return a value only when it has the expected type', () => {
        const filters = { governorate_id: 3, id_status: 'valid', flag: true };

        expect(numberFilter(filters, 'governorate_id')).toBe(3);
        expect(numberFilter(filters, 'id_status')).toBeUndefined();
        expect(stringFilter(filters, 'id_status')).toBe('valid');
        expect(stringFilter(filters, 'flag')).toBeUndefined();
        expect(stringFilter(filters, 'missing')).toBeUndefined();
    });
});
