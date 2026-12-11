export type Currency = 'USD' | 'ILS';

export const CURRENCY_LABELS: Record<Currency, string> = {
    USD: 'دولار',
    ILS: 'شيكل',
};

const ARABIC_INDIC_ZERO = 0x0660;
const EXTENDED_ARABIC_INDIC_ZERO = 0x06f0;

/** Converts Arabic-Indic and Persian digits to Western digits. */
export function toWesternDigits(value: string): string {
    return value.replace(/[٠-٩۰-۹]/g, (digit) => {
        const code = digit.charCodeAt(0);
        const zero =
            code >= EXTENDED_ARABIC_INDIC_ZERO
                ? EXTENDED_ARABIC_INDIC_ZERO
                : ARABIC_INDIC_ZERO;

        return String(code - zero);
    });
}

/** Normalizes what a user types into a numeric field: Western digits only, no spaces. */
export function normalizeNumericInput(value: string): string {
    return toWesternDigits(value)
        .replace(/٫/g, '.')
        .replace(/[٬‎‏\s,]/g, '')
        .replace(/[^\d.]/g, '');
}

/** Digits only, for identifiers such as national IDs and phone numbers. */
export function normalizeDigitsOnly(value: string): string {
    return toWesternDigits(value).replace(/\D/g, '');
}

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

function toDate(value: Date | string): Date | null {
    const date =
        typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            ? new Date(`${value}T00:00:00`)
            : new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

/** Formats a date as dd-mm-yyyy; returns an empty string for missing or invalid input. */
export function formatDate(value: Date | string | null | undefined): string {
    const date = value ? toDate(value) : null;

    if (!date) {
        return '';
    }

    return `${pad(date.getDate())}-${pad(date.getMonth() + 1)}-${date.getFullYear()}`;
}

/** Formats a number with Western digits and thousands separators. */
export function formatNumber(value: number, fractionDigits = 0): string {
    return new Intl.NumberFormat('en-US', {
        minimumFractionDigits: fractionDigits,
        maximumFractionDigits: fractionDigits,
    }).format(value);
}

/**
 * Formats an amount with its currency. Amounts of different currencies must
 * never be added together, so this only ever formats a single value.
 */
export function formatAmount(value: number, currency: Currency): string {
    const hasFraction = !Number.isInteger(value);

    return `${formatNumber(value, hasFraction ? 2 : 0)} ${CURRENCY_LABELS[currency]}`;
}

/** An amount with its currency label as the server sends them, or «—» while the study has no amount (not disbursed yet). */
export function formatMoney(
    amount: string | null | undefined,
    currencyLabel: string | null | undefined,
): string {
    return amount ? `${amount} ${currencyLabel ?? ''}`.trim() : '—';
}

/** «h:mm ص» / «h:mm م» from a 24-hour clock, the print-time style of the budget report. */
function meridiemTime(hour: number, minute: string): string {
    return `${hour % 12 || 12}:${minute} ${hour < 12 ? 'ص' : 'م'}`;
}

/**
 * Formats an instant as dd-mm-yyyy HH:mm (24 hours) in the given time zone, with Western digits.
 * With `twelveHour` the time reads «h:mm ص/م» instead (dd-mm-yyyy h:mm ص).
 * Show the result inside `<bdi dir="ltr">` so the parts keep their order inside Arabic text.
 */
export function formatDateTime(
    value: Date | string | null | undefined,
    timeZone?: string,
    twelveHour = false,
): string {
    const date = value ? new Date(value) : null;

    if (!date || Number.isNaN(date.getTime())) {
        return '';
    }

    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', {
            timeZone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(date)
            .map((part) => [part.type, part.value]),
    );

    if (twelveHour) {
        return `${parts.day}-${parts.month}-${parts.year} ${meridiemTime(Number(parts.hour), parts.minute)}`;
    }

    return `${parts.day}-${parts.month}-${parts.year} ${parts.hour}:${parts.minute}`;
}
