import { describe, expect, it } from 'vitest';
import {
    bulkChoices,
    choiceLabel,
    choicesPayload,
    defaultChoices,
    keepChoices,
    savedRows,
    unchosen,
} from '@/lib/import-diff';
import type { Choices, DiffRow } from '@/lib/import-diff';

const ROWS: DiffRow[] = [
    { row: 2, kind: 'name', allowed: ['ours', 'file', 'skip'], fields: [] },
    { row: 3, kind: 'missing', allowed: ['file', 'skip'], fields: [] },
    { row: 4, kind: 'missing', allowed: ['skip'], fields: [] },
    { row: 5, kind: 'other', allowed: ['ours', 'skip'], fields: [] },
];

describe('defaultChoices', () => {
    it('adds an unknown id when allowed, skips it otherwise, and starts a differing row on the file where allowed', () => {
        expect(defaultChoices(ROWS)).toEqual({
            2: 'file',
            3: 'file',
            4: 'skip',
        });
    });

    it('leaves a differing row that does not allow the file to the user', () => {
        expect(defaultChoices(ROWS)[5]).toBeUndefined();
    });
});

describe('bulkChoices', () => {
    it('keeps ours for the differing rows and the default for unknown ids', () => {
        expect(bulkChoices(ROWS, 'ours')).toEqual({
            2: 'ours',
            3: 'file',
            4: 'skip',
            5: 'ours',
        });
    });

    it('keeps the current choice of an unknown id', () => {
        expect(bulkChoices(ROWS, 'ours', { 3: 'skip' })[3]).toBe('skip');
    });

    it('sets the file on the differing rows that allow it and keeps the others as they are', () => {
        const current: Choices = { 2: 'ours', 3: 'skip', 5: 'skip' };

        expect(bulkChoices(ROWS, 'file', current)).toEqual({
            2: 'file',
            3: 'skip',
            4: 'skip',
            5: 'skip',
        });
    });

    it('leaves a row that allows no file and has no choice without one', () => {
        expect(bulkChoices(ROWS, 'file')[5]).toBeUndefined();
    });

    it('skips every row', () => {
        expect(bulkChoices(ROWS, 'skip')).toEqual({
            2: 'skip',
            3: 'skip',
            4: 'skip',
            5: 'skip',
        });
    });
});

describe('unchosen', () => {
    it('counts the rows without a choice, or with one the row does not allow', () => {
        expect(unchosen(ROWS, {})).toBe(4);
        expect(
            unchosen(ROWS, { 2: 'file', 3: 'ours', 4: 'skip', 5: 'ours' }),
        ).toBe(1);
        expect(
            unchosen(ROWS, { 2: 'file', 3: 'file', 4: 'skip', 5: 'skip' }),
        ).toBe(0);
    });
});

describe('savedRows', () => {
    it('leaves the skipped rows out', () => {
        const choices = { 2: 'skip', 3: 'file', 4: 'skip' } as const;

        expect(savedRows(10, ROWS, choices)).toBe(8);
    });
});

describe('choicesPayload', () => {
    it('sends only the choices of the rows that differ', () => {
        expect(choicesPayload(ROWS, { 2: 'file', 9: 'skip' })).toEqual({
            2: 'file',
        });
    });
});

describe('choiceLabel', () => {
    it('words the add of an unknown id differently from the file data', () => {
        expect(choiceLabel('missing', 'file')).toBe('إضافة كشخص جديد');
        expect(choiceLabel('name', 'file')).toBe('بيانات الملف');
        expect(choiceLabel('name', 'ours')).toBe('بياناتنا');
        expect(choiceLabel('name', 'skip')).toBe('تخطي الصف');
    });
});

describe('keepChoices', () => {
    it('keeps the choice made for a row whose difference is unchanged', () => {
        expect(keepChoices({ 2: 'ours', 3: 'skip' }, ROWS, ROWS)).toEqual({
            2: 'ours',
            3: 'skip',
            4: 'skip',
        });
    });

    it('keeps an explicit «بياناتنا» after a re-check instead of the file default', () => {
        const kept = keepChoices({ 2: 'ours' }, ROWS, ROWS);

        expect(kept[2]).toBe('ours');
    });

    it('drops a choice the row no longer allows and a row that no longer differs', () => {
        const previous: Choices = { 2: 'ours', 4: 'file', 9: 'skip' };
        const kept = keepChoices(previous, ROWS, ROWS);

        expect(kept).toEqual({ 2: 'ours', 3: 'file', 4: 'skip' });
        expect(kept[5]).toBeUndefined();
    });

    it('is the defaults when nothing was chosen', () => {
        expect(keepChoices({}, ROWS, ROWS)).toEqual(defaultChoices(ROWS));
    });

    it('asks again when the difference of the row changed after a fix', () => {
        const field = { field: 'full_name', label: 'الاسم' };
        const before: DiffRow[] = [
            {
                row: 2,
                kind: 'name',
                allowed: ['ours', 'file', 'skip'],
                fields: [{ ...field, ours: 'اسم أ', file: 'اسم ب' }],
            },
        ];
        const after: DiffRow[] = [
            {
                ...before[0],
                fields: [{ ...field, ours: 'اسم أ', file: 'اسم ج' }],
            },
        ];

        const chose: Choices = { 2: 'file' };

        expect(keepChoices(chose, before, before)).toEqual(chose);
        expect(keepChoices(chose, before, after)).toEqual({});
        expect(keepChoices(chose, [], before)).toEqual({});
    });

    it('asks again when the kind of the row changed', () => {
        const before: DiffRow[] = [ROWS[0]];
        const after: DiffRow[] = [{ ...ROWS[0], kind: 'other' }];

        expect(keepChoices({ 2: 'ours' }, before, after)).toEqual({});
    });

    it('gives the file default to a row that never had a choice', () => {
        const fresh: DiffRow[] = [{ ...ROWS[0], row: 7 }];

        expect(keepChoices({}, [], fresh)).toEqual({ 7: 'file' });
        expect(keepChoices({ 2: 'ours' }, [ROWS[0]], fresh)).toEqual({
            7: 'file',
        });
    });
});
