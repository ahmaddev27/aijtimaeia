export type Currency = 'USD' | 'ILS';

const CURRENCY_LABELS: Record<Currency, string> = {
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
