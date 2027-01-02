import { describe, expect, it } from 'vitest';
import {
    cleanForSubmit,
    dropsData,
    EMPTY_CHILD,
    EMPTY_MARTYR,
    isMissing,
    isRequired,
    MAX_CHILDREN,
    missingCount,
    resizeChildren,
    spouseTitle,
} from './form-values';

const child = { ...EMPTY_CHILD, full_name: 'ابن تجريبي' };

describe('required fields', () => {
    it('asks for the work details only of an employee', () => {
        expect(isRequired(EMPTY_MARTYR, 'employer')).toBe(false);
        expect(
            isRequired({ ...EMPTY_MARTYR, is_employed: '1' }, 'employer'),
        ).toBe(true);
    });

    it('asks for the free title only with the «other» rank', () => {
        expect(isRequired(EMPTY_MARTYR, 'rank_other')).toBe(false);
        expect(
            isRequired({ ...EMPTY_MARTYR, rank: 'other' }, 'rank_other'),
        ).toBe(true);
    });

    it('marks a required box as missing until it is filled', () => {
        expect(isMissing(EMPTY_MARTYR, 'agent_name')).toBe(true);
        expect(
            isMissing({ ...EMPTY_MARTYR, agent_name: 'وكيل' }, 'agent_name'),
        ).toBe(false);
        expect(isMissing(EMPTY_MARTYR, 'org_area')).toBe(false);
    });

    it('counts the family rows unless the martyr was single', () => {
        const married = { ...EMPTY_MARTYR, marital_status: 'married' };
        const withChild = { ...married, children: [child] };

        expect(missingCount(withChild)).toBe(missingCount(married) + 3);
        expect(
            missingCount({ ...withChild, marital_status: 'single' }),
        ).toBe(missingCount({ ...married, marital_status: 'single' }));
    });
});

describe('the children rows', () => {
    it('keeps the typed rows when the number grows', () => {
        const rows = resizeChildren([child], 3);

        expect(rows).toHaveLength(3);
        expect(rows[0]).toEqual(child);
        expect(rows[2]).toEqual(EMPTY_CHILD);
    });

    it('never goes over the limit', () => {
        expect(resizeChildren([], 99)).toHaveLength(MAX_CHILDREN);
    });

    it('knows when a smaller number drops typed data', () => {
        const rows = [child, { ...EMPTY_CHILD }];

        expect(dropsData(rows, 1)).toBe(false);
        expect(dropsData(rows, 0)).toBe(true);
    });
});

describe('cleanForSubmit', () => {
    const typed = {
        ...EMPTY_MARTYR,
        marital_status: 'single',
        is_employed: '0',
        employer: 'جهة',
        rank: 'arena_member',
        rank_other: 'صفة',
        children: [child],
    };

    it('empties what is hidden', () => {
        expect(cleanForSubmit(typed)).toMatchObject({
            employer: '',
            rank_other: '',
            children: [],
            spouses: [],
        });
    });

    it('keeps what is shown', () => {
        const shown = cleanForSubmit({
            ...typed,
            marital_status: 'married',
            is_employed: '1',
            rank: 'other',
        });

        expect(shown).toMatchObject({
            employer: 'جهة',
            rank_other: 'صفة',
            children: [child],
        });
    });
});

it('names the spouse by the gender of the martyr', () => {
    expect(spouseTitle('male')).toBe('الزوجة');
    expect(spouseTitle('female')).toBe('الزوج');
    expect(spouseTitle('')).toBe('الزوج/ة');
});
