import type { BudgetAmounts, ReportRow } from './types';

export type ReportColumn =
    | 'number'
    | 'name'
    | 'spent'
    | 'monthly'
    | 'carried'
    | 'available'
    | 'extra'
    | 'remaining';

export const REPORT_COLUMNS: { key: ReportColumn; title: string }[] = [
    { key: 'number', title: 'الرقم' },
    { key: 'name', title: 'المحافظة' },
    { key: 'spent', title: 'المبلغ المصروف' },
    { key: 'monthly', title: 'المبلغ الشهري' },
    { key: 'carried', title: 'مبلغ مرحّل' },
    { key: 'available', title: 'المبلغ المتوفر' },
    { key: 'extra', title: 'رصيد إضافي' },
    { key: 'remaining', title: 'المبلغ المتبقي' },
];

// The committee's template colours, one place. Light values are the template's;
// dark values are muted so the dark theme never shows bright pastel blocks.
// The orange zero text is #A9470C (the template's #C65911 is 3.8:1 on the pastel fill, below AA).
export const REPORT_TONES = {
    header: 'border-[#BFBFBF] bg-[#FFD966] font-bold text-[#3F3F3F] dark:border-slate-600 dark:bg-amber-900/60 dark:text-amber-50',
    label: 'border-[#BFBFBF] bg-[#F2F2F2] text-[#262626] dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100',
    monthly:
        'border-[#BFBFBF] bg-[#DAEEF3] text-[#262626] dark:border-slate-600 dark:bg-sky-950 dark:text-sky-50',
    amount: 'border-[#BFBFBF] bg-[#FCE4D6] text-[#262626] dark:border-slate-600 dark:bg-orange-950 dark:text-orange-50',
    plain: 'border-[#BFBFBF] bg-white text-[#262626] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100',
    remainingTotal:
        'border-[#BFBFBF] bg-[#E2EFDA] text-[#375623] dark:border-slate-600 dark:bg-green-950 dark:text-green-100',
    zero: 'text-[#A9470C] dark:text-orange-300',
} as const;

const ZERO_COLUMNS: ReportColumn[] = ['spent', 'remaining'];

export function isZero(amount: string): boolean {
    return Number(amount) === 0;
}

/** The fill and text classes of one body or total cell. */
export function cellClass(
    column: ReportColumn,
    options: { total: boolean; amount?: string },
): string {
    const { total, amount } = options;
    const zero =
        amount !== undefined && ZERO_COLUMNS.includes(column) && isZero(amount)
            ? REPORT_TONES.zero
            : '';

    return [baseTone(column, total), total ? 'font-bold' : '', zero]
        .filter(Boolean)
        .join(' ');
}

function baseTone(column: ReportColumn, total: boolean): string {
    if (!total) {
        return bodyTone(column);
    }

    if (column === 'remaining') {
        return REPORT_TONES.remainingTotal;
    }

    return column === 'carried' ? REPORT_TONES.amount : REPORT_TONES.plain;
}

function bodyTone(column: ReportColumn): string {
    if (column === 'number' || column === 'name') {
        return REPORT_TONES.label;
    }

    return column === 'monthly' ? REPORT_TONES.monthly : REPORT_TONES.amount;
}

export type ParsedKey = { kind: 'governorate' | 'fund'; id: number };

/** 'g3' is governorate 3, 'f2' is fund 2; anything else is not a line. */
export function parseLineKey(key: string): ParsedKey | null {
    const match = /^([gf])(\d+)$/.exec(key);

    if (!match) {
        return null;
    }

    return {
        kind: match[1] === 'g' ? 'governorate' : 'fund',
        id: Number(match[2]),
    };
}

const AMOUNT_FIELDS: (keyof BudgetAmounts)[] = [
    'spent',
    'monthly',
    'carried',
    'available',
    'extra',
    'remaining',
];

/** The six amounts of a report row, in column order. */
export function rowAmounts(row: ReportRow): [ReportColumn, string][] {
    return AMOUNT_FIELDS.map((field) => [field, row[field]]);
}

/** The dollar/shekel part of the title line shown above the report. */
export function reportTitle(
    currencyLabel: string,
    monthName: string,
    year: number,
): string {
    return `جميع البنود المالية بعملة ${currencyLabel} لموازنة شهر ${monthName} لعام ${year}`;
}
