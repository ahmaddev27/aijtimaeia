import { describe, expect, it } from 'vitest';
import {
    EMPTY_PERSON,
    lockedFields,
    personFields,
} from '@/lib/case-study';
import type { FoundPerson } from '@/lib/case-study';

describe('personFields', () => {
    it('turns a missing value into an empty, editable field', () => {
        const found = {
            id: 1,
            ...Object.fromEntries(
                Object.keys(EMPTY_PERSON).map((key) => [key, null]),
            ),
            full_name: 'اسم تجريبي',
        } as FoundPerson;

        const fields = personFields(found);

        expect(fields.full_name).toBe('اسم تجريبي');
        expect(fields.address).toBe('');
        expect(fields.governorate_id).toBeNull();
    });
});

describe('lockedFields', () => {
    it('locks the fields that have a value and leaves the empty ones open', () => {
        const locked = lockedFields({
            ...EMPTY_PERSON,
            full_name: 'اسم تجريبي',
            governorate_id: 3,
        });

        expect([...locked].sort()).toEqual(['full_name', 'governorate_id']);
    });

    it('locks nothing for a person entered by hand', () => {
        expect(lockedFields(null).size).toBe(0);
    });
});
