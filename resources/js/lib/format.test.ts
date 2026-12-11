import { describe, expect, it } from 'vitest';
import {
    formatAmount,
    formatDate,
    formatDateTime,
    formatMoney,
    formatNumber,
    normalizeDigitsOnly,
    normalizeNumericInput,
    toWesternDigits,
} from '@/lib/format';

describe('toWesternDigits', () => {
    it('converts Arabic-Indic and Persian digits', () => {
        expect(toWesternDigits('٠١٢٣٤٥٦٧٨٩')).toBe('0123456789');
        expect(toWesternDigits('۰۱۲۳۴۵۶۷۸۹')).toBe('0123456789');
    });

    it('keeps other characters untouched', () => {
        expect(toWesternDigits('رقم ١٢ab')).toBe('رقم 12ab');
    });
});

describe('normalizeNumericInput', () => {
    it('strips separators and non numeric characters', () => {
        expect(normalizeNumericInput('١٢٣٬٤٥٦')).toBe('123456');
        expect(normalizeNumericInput('1 234,5abc')).toBe('12345');
    });

    it('maps the Arabic decimal separator', () => {
        expect(normalizeNumericInput('١٢٫٥')).toBe('12.5');
    });
});

describe('normalizeDigitsOnly', () => {
    it('keeps digits only', () => {
        expect(normalizeDigitsOnly('٩٠-١٢ 3.4')).toBe('901234');
    });
});

describe('formatDate', () => {
    it('formats as dd-mm-yyyy', () => {
        expect(formatDate('2026-03-07')).toBe('07-03-2026');
        expect(formatDate(new Date(2026, 10, 19))).toBe('19-11-2026');
    });

    it('returns an empty string for missing or invalid values', () => {
        expect(formatDate(null)).toBe('');
        expect(formatDate(undefined)).toBe('');
        expect(formatDate('not a date')).toBe('');
    });
});

describe('formatNumber and formatAmount', () => {
    it('uses Western digits with separators', () => {
        expect(formatNumber(1234567)).toBe('1,234,567');
    });

    it('always shows the currency', () => {
        expect(formatAmount(1500, 'USD')).toBe('1,500 دولار');
        expect(formatAmount(99.5, 'ILS')).toBe('99.50 شيكل');
    });
});

describe('formatMoney', () => {
    it('joins the amount and the currency label', () => {
        expect(formatMoney('150.00', 'دولار')).toBe('150.00 دولار');
    });

    it('shows a dash while the study has no amount', () => {
        expect(formatMoney(null, null)).toBe('—');
        expect(formatMoney(undefined, 'دولار')).toBe('—');
    });
});

describe('formatDateTime', () => {
    it('formats as dd-mm-yyyy HH:mm in the given time zone', () => {
        expect(formatDateTime('2026-11-25T18:06:00Z', 'UTC')).toBe('25-11-2026 18:06');
        expect(formatDateTime('2026-11-25T23:30:00Z', 'Etc/GMT-2')).toBe('26-11-2026 01:30');
    });

    it('uses 24 hours at midnight', () => {
        expect(formatDateTime('2026-01-02T00:05:00Z', 'UTC')).toBe('02-01-2026 00:05');
    });

    it('reads h:mm ص/م in twelve-hour mode', () => {
        expect(formatDateTime('2026-11-25T18:06:00Z', 'UTC', true)).toBe('25-11-2026 6:06 م');
        expect(formatDateTime('2026-01-02T00:05:00Z', 'UTC', true)).toBe('02-01-2026 12:05 ص');
        expect(formatDateTime('2026-01-02T12:00:00Z', 'UTC', true)).toBe('02-01-2026 12:00 م');
        expect(formatDateTime('2026-01-02T09:30:00Z', 'UTC', true)).toBe('02-01-2026 9:30 ص');
    });

    it('returns an empty string for missing or invalid input', () => {
        expect(formatDateTime(null)).toBe('');
        expect(formatDateTime('not a date')).toBe('');
    });
});
