import { toWesternDigits } from '@/lib/format';

const DISPLAY_LENGTH = 10;

export const DATE_ERROR =
    'التاريخ غير صحيح. اكتبه بالشكل يوم-شهر-سنة، مثل 25-11-2026.';

export const DATE_INCOMPLETE_ERROR =
    'التاريخ غير مكتمل. اكتبه بالشكل يوم-شهر-سنة، مثل 25-11-2026.';

/** The server refuses dates before this one (and in the future). */
export const MIN_YEAR = 1900;

const DISPLAY_TIME_ZONE = 'Asia/Gaza';
const ISO_PASTE = /^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?$/;

/** Today as Y-m-d in the business time zone, so the browser's own zone cannot shift the limit. */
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
 * dd-mm-yyyy to Y-m-d, or null when the text is incomplete, the date does not exist,
 * or it falls before 1900 or after today (what the server accepts).
 */
export function parseDisplayDate(
    text: string,
    today: string = todayIso(),
): string | null {
    const match = /^(\d{2})-(\d{2})-(\d{4})$/.exec(toWesternDigits(text).trim());

    if (!match) {
        return null;
    }

    const [, day, month, year] = match;
    const daysInMonth = new Date(Date.UTC(+year, +month, 0)).getUTCDate();
    const valid = +year >= MIN_YEAR && +month >= 1 && +month <= 12;
    const iso = `${year}-${month}-${day}`;

    return valid && +day >= 1 && +day <= daysInMonth && iso <= today
        ? iso
        : null;
}

/** Y-m-d (or a date-time string starting with it) to dd-mm-yyyy; empty when missing. */
export function formatIsoDate(iso: string | null | undefined): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '');

    return match ? `${match[3]}-${match[2]}-${match[1]}` : '';
}

/**
 * An Arabic message once the text is a complete date that is still not a real one.
 * With `leaving` (the field lost focus) a non-empty partial text is reported too.
 */
export function dateInputError(
    text: string,
    leaving = false,
    today?: string,
): string | null {
    if (text.length < DISPLAY_LENGTH) {
        return leaving && text !== '' ? DATE_INCOMPLETE_ERROR : null;
    }

    return parseDisplayDate(text, today) === null ? DATE_ERROR : null;
}
