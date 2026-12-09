import { toWesternDigits } from '@/lib/format';

const DISPLAY_LENGTH = 10;

export const DATE_ERROR =
    'التاريخ غير صحيح. اكتبه بالشكل يوم-شهر-سنة، مثل 25-11-2026.';

export const DATE_INCOMPLETE_ERROR =
    'التاريخ غير مكتمل. اكتبه بالشكل يوم-شهر-سنة، مثل 25-11-2026.';

/**
 * The server accepts only dates after this one (`after:1900-01-01`), so the day itself is refused.
 * Every date field keeps this lower bound; only birth dates also have an upper one (today).
 */
export const DATE_AFTER = '1900-01-01';

/** The server's business time zone (config app.business_timezone), which decides what "today" is. */
const DISPLAY_TIME_ZONE = 'Asia/Gaza';
const ISO_PASTE = /^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?$/;

/**
 * Today as Y-m-d in the business time zone. The server computes `before_or_equal` from the same
 * zone (BusinessTime::today()), so the browser's own zone cannot shift the limit.
 */
export function todayIso(now: Date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: DISPLAY_TIME_ZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(now);
}

/** Keeps the digits (Arabic-Indic too) and inserts the dashes: 25112026 becomes 25-11-2026. */
export function formatDateInput(raw: string): string {
    const pasted = ISO_PASTE.exec(toWesternDigits(raw).trim());

    if (pasted) {
        const [, year, month, day] = pasted;

        return `${day.padStart(2, '0')}-${month.padStart(2, '0')}-${year}`;
    }

    const digits = toWesternDigits(raw).replace(/\D/g, '').slice(0, 8);

    return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)]
        .filter((part) => part !== '')
        .join('-');
}

/**
 * dd-mm-yyyy to Y-m-d, or null when the text is incomplete, the date does not exist, or it is
 * not after 1900-01-01. With `max` (a birth date passes `todayIso()`) later dates are refused too.
 */
export function parseDisplayDate(
    text: string,
    max: string | null = null,
): string | null {
    const match = /^(\d{2})-(\d{2})-(\d{4})$/.exec(toWesternDigits(text).trim());

    if (!match) {
        return null;
    }

    const [, day, month, year] = match;
    const daysInMonth = new Date(Date.UTC(+year, +month, 0)).getUTCDate();
    const real =
        +month >= 1 && +month <= 12 && +day >= 1 && +day <= daysInMonth;
    const iso = `${year}-${month}-${day}`;

    return real && iso > DATE_AFTER && (max === null || iso <= max)
        ? iso
        : null;
}

/**
 * What typing `text` means for the parent: '' for an empty field (clears the value), the
 * Y-m-d for a valid date, and null for anything else, which must leave the parent unchanged.
 */
export function typedDateValue(
    text: string,
    max: string | null = null,
): string | null {
    return text === '' ? '' : parseDisplayDate(text, max);
}

/** Y-m-d (or a date-time string starting with it) to dd-mm-yyyy; empty when missing. */
export function formatIsoDate(iso: string | null | undefined): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '');

    return match ? `${match[3]}-${match[2]}-${match[1]}` : '';
}

/** What the period button shows: both ends, one end, or the placeholder. */
export function rangeLabel(from: string, to: string): string {
    const start = formatIsoDate(from);
    const end = formatIsoDate(to);

    if (start && end) {
        return `${start} ← ${end}`;
    }

    if (start) {
        return `من ${start}`;
    }

    return end ? `حتى ${end}` : 'اختر الفترة';
}

/**
 * An Arabic message once the text is a complete date that is still not a real one.
 * With `leaving` (the field lost focus) a non-empty partial text is reported too.
 */
export function dateInputError(
    text: string,
    leaving = false,
    max: string | null = null,
): string | null {
    if (text.length < DISPLAY_LENGTH) {
        return leaving && text !== '' ? DATE_INCOMPLETE_ERROR : null;
    }

    return parseDisplayDate(text, max) === null ? DATE_ERROR : null;
}
