import { toWesternDigits } from '@/lib/format';

const DISPLAY_LENGTH = 10;

export const DATE_ERROR =
    'التاريخ غير صحيح. اكتبه بالشكل يوم-شهر-سنة، مثل 25-11-2026.';

/** Keeps the digits (Arabic-Indic too) and inserts the dashes: 25112026 becomes 25-11-2026. */
export function formatDateInput(raw: string): string {
    const digits = toWesternDigits(raw).replace(/\D/g, '').slice(0, 8);

    return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)]
        .filter((part) => part !== '')
        .join('-');
}

/** dd-mm-yyyy to Y-m-d, or null when the text is incomplete or the date does not exist. */
export function parseDisplayDate(text: string): string | null {
    const match = /^(\d{2})-(\d{2})-(\d{4})$/.exec(toWesternDigits(text).trim());

    if (!match) {
        return null;
    }

    const [, day, month, year] = match;
    const daysInMonth = new Date(Date.UTC(+year, +month, 0)).getUTCDate();
    const valid = +year >= 1000 && +month >= 1 && +month <= 12;

    return valid && +day >= 1 && +day <= daysInMonth
        ? `${year}-${month}-${day}`
        : null;
}

/** Y-m-d (or a date-time string starting with it) to dd-mm-yyyy; empty when missing. */
export function formatIsoDate(iso: string | null | undefined): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '');

    return match ? `${match[3]}-${match[2]}-${match[1]}` : '';
}

/** An Arabic message only once the text is complete and still not a real date. */
export function dateInputError(text: string): string | null {
    if (text.length < DISPLAY_LENGTH) {
        return null;
    }

    return parseDisplayDate(text) === null ? DATE_ERROR : null;
}
