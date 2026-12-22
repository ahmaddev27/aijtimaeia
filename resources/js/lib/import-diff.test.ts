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
import type { DiffRow } from '@/lib/import-diff';

const ROWS: DiffRow[] = [
    { row: 2, kind: 'name', allowed: ['ours', 'file', 'skip'], fields: [] },
    { row: 3, kind: 'missing', allowed: ['file', 'skip'], fields: [] },
    { row: 4, kind: 'missing', allowed: ['skip'], fields: [] },
];

describe('defaultChoices', () => {
    it('adds an unknown id when allowed, skips it otherwise, and leaves differing rows to the user', () => {
        expect(defaultChoices(ROWS)).toEqual({ 3: 'file', 4: 'skip' });
    });
});

describe('bulkChoices', () => {
    it('keeps ours for the differing rows and the default for unknown ids', () => {
        expect(bulkChoices(ROWS, 'ours')).toEqual({
            2: 'ours',
            3: 'file',
            4: 'skip',
        });
    });

    it('skips every row', () => {
        expect(bulkChoices(ROWS, 'skip')).toEqual({
            2: 'skip',
            3: 'skip',
            4: 'skip',
        });
    });
});

describe('unchosen', () => {
    it('counts the rows without a choice, or with one the row does not allow', () => {
        expect(unchosen(ROWS, {})).toBe(3);
        expect(unchosen(ROWS, { 2: 'file', 3: 'ours', 4: 'skip' })).toBe(1);
        expect(unchosen(ROWS, { 2: 'file', 3: 'file', 4: 'skip' })).toBe(0);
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
    it('keeps the choice made for a row that still differs and still allows it', () => {
        expect(keepChoices({ 2: 'ours', 3: 'skip' }, ROWS)).toEqual({
            2: 'ours',
            3: 'skip',
            4: 'skip',
        });
    });

    it('drops a choice the row no longer allows and a row that no longer differs', () => {
        const kept = keepChoices({ 2: 'ours', 4: 'file', 9: 'skip' }, ROWS);

        expect(kept).toEqual({
            2: 'ours',
            3: 'file',
            4: 'skip',
        });
    });

    it('is the defaults when nothing was chosen', () => {
        expect(keepChoices({}, ROWS)).toEqual(defaultChoices(ROWS));
    });
});
