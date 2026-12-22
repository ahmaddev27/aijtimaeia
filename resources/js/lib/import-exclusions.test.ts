import { describe, expect, it } from 'vitest';
import type { ImportIssue } from '@/lib/case-study-import';
import {
    appendExclusions,
    correctionsWithoutExcluded,
    excludedNote,
    excludeRow,
    exclusionsField,
    firstOfEachRow,
    hasExclusions,
    refusedFixes,
    restoreRow,
    sameExclusions,
    withoutExcluded,
} from '@/lib/import-exclusions';

const issue = (row: number, key: string): ImportIssue => ({
    row,
    column: key,
    message: 'خطأ',
    key,
    value: null,
});

describe('excludeRow and restoreRow', () => {
    it('keeps the rows ascending and without repeats', () => {
        expect(excludeRow(excludeRow([5], 3), 5)).toEqual([3, 5]);
    });

    it('brings a row back and leaves the others', () => {
        expect(restoreRow([3, 5, 8], 5)).toEqual([3, 8]);
        expect(restoreRow([3], 9)).toEqual([3]);
    });

    it('does not change the list it was given', () => {
        const before = [3];

        excludeRow(before, 2);
        restoreRow(before, 3);

        expect(before).toEqual([3]);
    });
});

describe('hasExclusions and sameExclusions', () => {
    it('tells whether any row is left out', () => {
        expect(hasExclusions([])).toBe(false);
        expect(hasExclusions([2])).toBe(true);
    });

    it('is the check that decides whether the last check is stale', () => {
        expect(sameExclusions([2, 4], [2, 4])).toBe(true);
        expect(sameExclusions([2], [])).toBe(false);
        expect(sameExclusions([2, 4], [2, 5])).toBe(false);
    });
});

describe('withoutExcluded and firstOfEachRow', () => {
    const issues = [issue(2, 'a'), issue(2, 'b'), issue(3, 'a'), issue(4, 'a')];

    it('hides every issue of a row left out', () => {
        expect(withoutExcluded(issues, [2, 4])).toEqual([issues[2]]);
        expect(withoutExcluded(issues, [])).toEqual(issues);
    });

    it('marks one issue per row, the first', () => {
        expect([...firstOfEachRow(issues)]).toEqual([
            issues[0],
            issues[2],
            issues[3],
        ]);
    });
});

describe('correctionsWithoutExcluded', () => {
    it('drops the typed fixes of the rows left out and keeps the rest', () => {
        const typed = { 2: { gender: 'ذكر' }, 3: { gender: 'أنثى' } };

        expect(correctionsWithoutExcluded(typed, [3])).toEqual({
            2: { gender: 'ذكر' },
        });
        expect(correctionsWithoutExcluded(typed, [])).toEqual(typed);
    });

    it('does not lose the typed fixes of the row it was given', () => {
        const typed = { 3: { gender: 'أنثى' } };

        correctionsWithoutExcluded(typed, [3]);

        expect(typed).toEqual({ 3: { gender: 'أنثى' } });
    });
});

describe('exclusionsField and appendExclusions', () => {
    it('sends the rows as one JSON field, or nothing for none', () => {
        expect(exclusionsField([3, 5])).toEqual({ excluded_rows: '[3,5]' });
        expect(exclusionsField([])).toEqual({});
    });

    it('adds that one field to a multipart request', () => {
        const data = new FormData();

        appendExclusions(data, [3, 5]);
        appendExclusions(data, []);

        expect([...data.keys()]).toEqual(['excluded_rows']);
        expect(data.get('excluded_rows')).toBe('[3,5]');
    });
});

describe('excludedNote', () => {
    it('says how many rows were left out and which', () => {
        expect(excludedNote([3, 5])).toBe(
            'استُثني 2 صف: 3، 5. لا تُستورد هذه الصفوف من هذا الملف مرة ثانية، فضعها في ملف جديد.',
        );
    });

    it('says nothing when none were', () => {
        expect(excludedNote([])).toBeNull();
        expect(excludedNote(undefined)).toBeNull();
    });
});

describe('refusedFixes', () => {
    it('gives the message about the corrections or the excluded rows', () => {
        expect(refusedFixes({ corrections: 'أ', excluded_rows: 'ب' })).toBe('أ');
        expect(refusedFixes({ excluded_rows: 'ب' })).toBe('ب');
        expect(refusedFixes({ file: 'ج' })).toBeNull();
    });
});
