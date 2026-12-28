import { describe, expect, it } from 'vitest';
import { EMPTY_PERSON } from '@/lib/case-study';
import { applyTyped, mergeTyped, searchableName } from '@/lib/close-names';

const stored = {
    ...EMPTY_PERSON,
    full_name: 'محمود تجريبي',
    governorate_id: 1,
};

describe('typed data on a chosen name', () => {
    it('fills the empty fields and lists what disagrees', () => {
        const merged = mergeTyped(stored, {
            ...EMPTY_PERSON,
            full_name: 'محمد تجريبي',
            address: 'عنوان تجريبي',
            governorate_id: 2,
            sector_id: 5,
        });

        expect(merged.person.address).toBe('عنوان تجريبي');
        expect(merged.person.full_name).toBe('محمود تجريبي');
        expect(merged.person.sector_id).toBeNull();
        expect(merged.differences).toEqual([
            'full_name',
            'governorate_id',
            'sector_id',
        ]);
    });

    it('takes a typed place together with what stands under it', () => {
        const typed = { ...EMPTY_PERSON, governorate_id: 2 };

        const person = applyTyped({ ...stored, sector_id: 3 }, typed, [
            'governorate_id',
        ]);

        expect(person.governorate_id).toBe(2);
        expect(person.sector_id).toBeNull();
    });

    it('never takes the name or the id together with the rest', () => {
        const typed = { ...EMPTY_PERSON, full_name: 'محمد', address: 'عنوان' };

        const person = applyTyped(stored, typed, [
            'national_id',
            'full_name',
            'address',
        ]);

        expect(person.full_name).toBe(stored.full_name);
        expect(person.address).toBe('عنوان');
    });

    it('clears the sector and region under another governorate', () => {
        const person = applyTyped(
            { ...stored, sector_id: 3, region_id: 4 },
            { ...EMPTY_PERSON, governorate_id: 2 },
            ['governorate_id'],
        );

        expect([person.sector_id, person.region_id]).toEqual([null, null]);
    });

    it('searches from two words of two letters', () => {
        expect(searchableName('محمود')).toBe(false);
        expect(searchableName('محمود س')).toBe(false);
        expect(searchableName('محمود سا')).toBe(true);
    });
});
