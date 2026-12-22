import { describe, expect, it } from 'vitest';
import {
    appendCorrections,
    correctedWithoutError,
    correctionsField,
    hasCorrections,
    isNumericKey,
    listFor,
    sameCorrections,
    sameFile,
    shownText,
    suggestionsFor,
    withCorrection,
} from '@/lib/import-corrections';

const ALLOWED = {
    governorate: ['محافظة أ', 'محافظة ب'],
    currency: ['شيكل', 'دولار'],
    committee: ['لجنة تجريبية'],
};

describe('withCorrection', () => {
    it('sets one cell and keeps the others', () => {
        const first = withCorrection({}, 2, 'governorate', 'محافظة أ');
        const second = withCorrection(first, 2, 'gender', 'ذكر');
        const third = withCorrection(second, 5, 'amount', '100');

        expect(third).toEqual({
            2: { governorate: 'محافظة أ', gender: 'ذكر' },
            5: { amount: '100' },
        });
    });

    it('does not change the corrections it was given', () => {
        const before = withCorrection({}, 2, 'governorate', 'محافظة أ');

        withCorrection(before, 2, 'governorate', 'محافظة ب');

        expect(before).toEqual({ 2: { governorate: 'محافظة أ' } });
    });

    it('keeps an emptied cell as an empty text', () => {
        expect(withCorrection({}, 3, 'phone_primary', '')).toEqual({
            3: { phone_primary: '' },
        });
    });
});

describe('shownText', () => {
    it('shows what the user typed, else what the check saw, else nothing', () => {
        const typed = { 2: { governorate: 'ب' }, 4: { governorate: '' } };

        expect(shownText(typed, 2, 'governorate', 'خطأ')).toBe('ب');
        expect(shownText(typed, 3, 'governorate', 'خطأ')).toBe('خطأ');
        expect(shownText(typed, 3, 'governorate', null)).toBe('');
        expect(shownText(typed, 4, 'governorate', 'خطأ')).toBe('');
    });
});

describe('hasCorrections and sameCorrections', () => {
    it('tells an empty set from one with cells', () => {
        expect(hasCorrections({})).toBe(false);
        expect(hasCorrections({ 2: { amount: '1' } })).toBe(true);
    });

    it('compares what the server would read', () => {
        const one = withCorrection({}, 2, 'amount', '1');
        const same = withCorrection({}, 2, 'amount', '1');
        const other = withCorrection({}, 2, 'amount', '2');

        expect(sameCorrections(one, same)).toBe(true);
        expect(sameCorrections(one, other)).toBe(false);
        expect(sameCorrections(one, {})).toBe(false);
    });
});

describe('the field of a column', () => {
    it('offers a list for the list columns and the currency list for the rent currency', () => {
        expect(listFor('governorate', ALLOWED)).toEqual(ALLOWED.governorate);
        expect(listFor('rent_currency', ALLOWED)).toEqual(ALLOWED.currency);
        expect(listFor('full_name', ALLOWED)).toBeNull();
        expect(listFor('sender', ALLOWED)).toBeNull();
    });

    it('suggests the committees for the sender only', () => {
        expect(suggestionsFor('sender', ALLOWED)).toEqual(ALLOWED.committee);
        expect(suggestionsFor('full_name', ALLOWED)).toEqual([]);
        expect(suggestionsFor('sender', {})).toEqual([]);
    });

    it('asks for the numeric keyboard on ids, phones and amounts', () => {
        for (const key of [
            'national_id',
            'phone_primary',
            'amount',
            'family_size',
            'rent_amount',
        ]) {
            expect(isNumericKey(key)).toBe(true);
        }

        expect(isNumericKey('full_name')).toBe(false);
    });
});

describe('correctedWithoutError', () => {
    const corrected = [
        { row: 2, key: 'governorate', column: 'المحافظة', value: 'محافظة أ' },
        { row: 3, key: 'gender', column: 'الجنس', value: 'ذكر' },
    ];

    it('keeps the cells that no longer have an error', () => {
        const errors = [
            { row: 3, column: 'الجنس', message: 'خطأ', key: 'gender' },
        ];

        const left = correctedWithoutError(corrected, errors);

        expect(left).toEqual([corrected[0]]);
    });

    it('keeps every cell when nothing fails', () => {
        expect(correctedWithoutError(corrected, [])).toEqual(corrected);
    });
});

describe('appendCorrections', () => {
    it('sends all the cells as one JSON field', () => {
        const data = new FormData();
        const fixes = {
            2: { governorate: 'محافظة أ' },
            5: { amount: '100', gender: '' },
        };

        appendCorrections(data, fixes);

        expect([...data.keys()]).toEqual(['corrections']);
        expect(JSON.parse(String(data.get('corrections')))).toEqual(fixes);
    });

    it('adds nothing for no corrections', () => {
        const data = new FormData();

        appendCorrections(data, {});

        expect([...data.keys()]).toEqual([]);
        expect(correctionsField({})).toEqual({});
    });
});

describe('sameFile', () => {
    const make = (name: string, body: string, lastModified: number) =>
        new File([body], name, { lastModified });

    it('is the same file when name, size and change time match', () => {
        const first = make('a.xlsx', 'xy', 5);
        const again = make('a.xlsx', 'zw', 5);

        expect(sameFile(first, again)).toBe(true);
    });

    it('is another file when anything differs, or one is missing', () => {
        const base = make('a.xlsx', 'xy', 5);

        expect(sameFile(base, make('b.xlsx', 'xy', 5))).toBe(false);
        expect(sameFile(base, make('a.xlsx', 'xyz', 5))).toBe(false);
        expect(sameFile(base, make('a.xlsx', 'xy', 6))).toBe(false);
        expect(sameFile(null, base)).toBe(false);
    });
});
