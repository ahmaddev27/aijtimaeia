import { describe, expect, it } from 'vitest';
import {
    DATE_ERROR,
    DATE_INCOMPLETE_ERROR,
    dateInputError,
    formatDateInput,
    formatIsoDate,
    parseDisplayDate,
    todayIso,
} from '@/lib/date-input';

describe('formatDateInput', () => {
    it.each([
        ['', ''],
        ['2', '2'],
        ['25', '25'],
        ['251', '25-1'],
        ['2511', '25-11'],
        ['25112', '25-11-2'],
        ['25112026', '25-11-2026'],
        ['25-11-2026', '25-11-2026'],
        ['251120261234', '25-11-2026'],
        ['٢٥١١٢٠٢٦', '25-11-2026'],
        ['2a5/1b1', '25-11'],
    ])('turns "%s" into "%s"', (raw, expected) => {
        expect(formatDateInput(raw)).toBe(expected);
    });
});

describe('parseDisplayDate', () => {
    it('returns the Y-m-d form of a real date', () => {
        expect(parseDisplayDate('25-11-2026')).toBe('2026-11-25');
        expect(parseDisplayDate('01-01-2000')).toBe('2000-01-01');
    });

    it('accepts the leap day only in a leap year', () => {
        expect(parseDisplayDate('29-02-2024')).toBe('2024-02-29');
        expect(parseDisplayDate('29-02-2023')).toBeNull();
    });

    it.each(['31-04-2026', '00-01-2026', '10-00-2026', '10-13-2026', '25-11-26', '25-11', ''])(
        'rejects "%s"',
        (text) => {
            expect(parseDisplayDate(text)).toBeNull();
        },
    );
});

describe('formatIsoDate', () => {
    it('shows dd-mm-yyyy', () => {
        expect(formatIsoDate('2026-11-25')).toBe('25-11-2026');
        expect(formatIsoDate('2026-11-25T10:30:00.000000Z')).toBe('25-11-2026');
    });

    it('is empty for a missing value', () => {
        expect(formatIsoDate(null)).toBe('');
        expect(formatIsoDate(undefined)).toBe('');
        expect(formatIsoDate('')).toBe('');
    });
});

describe('dateInputError', () => {
    it('stays silent while the text is incomplete or valid', () => {
        expect(dateInputError('')).toBeNull();
        expect(dateInputError('25-11')).toBeNull();
        expect(dateInputError('25-11-2026')).toBeNull();
    });

    it('gives an Arabic message for an impossible date', () => {
        expect(dateInputError('31-02-2026')).toBe(DATE_ERROR);
    });
});

describe('date limits and pasted ISO dates', () => {
    const today = '2026-11-26';

    it('turns a pasted Y-m-d into dd-mm-yyyy', () => {
        expect(formatDateInput('2026-11-25')).toBe('25-11-2026');
        expect(formatDateInput('2026-1-5')).toBe('05-01-2026');
        expect(formatDateInput('2026-11-25 10:30:00')).toBe('25-11-2026');
    });

    it('refuses years before 1900 and dates after today', () => {
        expect(parseDisplayDate('31-12-1899', today)).toBeNull();
        expect(parseDisplayDate('01-01-1900', today)).toBe('1900-01-01');
        expect(parseDisplayDate('26-11-2026', today)).toBe('2026-11-26');
        expect(parseDisplayDate('27-11-2026', today)).toBeNull();
    });

    it('reports a partial text only after the field was left', () => {
        expect(dateInputError('25-11-20')).toBeNull();
        expect(dateInputError('25-11-20', true)).toBe(DATE_INCOMPLETE_ERROR);
        expect(dateInputError('', true)).toBeNull();
        expect(dateInputError('27-11-2026', false, today)).toBe(DATE_ERROR);
    });

    it('gives today in the business time zone', () => {
        expect(todayIso(new Date('2026-11-25T22:30:00Z'))).toBe('2026-11-26');
    });
});
