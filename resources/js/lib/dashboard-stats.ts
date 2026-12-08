import type { Currency } from '@/lib/format';

export type MonthTotal = { month: string; total: number };
export type MonthAmounts = { month: string } & Record<Currency, string>;
export type StatusCounts = {
    pending: number;
    disbursed: number;
    rejected: number;
};
/** The humanitarian cases, apart from the structure's numbers: every stage, and the month's totals per currency. */
export type ExternalStats = {
    by_status: Record<string, number>;
    disbursed_month: Record<Currency, string>;
    rejected_month: number;
};
export type GovernorateCount = { id: number; name: string; total: number };
export type ReviewTypeCount = { type: string; label: string; total: number };

/** Every section is optional: the server sends only what the user may see. */
export type DashboardStats = {
    persons: number;
    persons_needing_review: number;
    persons_by_governorate: GovernorateCount[];
    pending: number;
    oldest_pending_at: string | null;
    by_status: StatusCounts;
    disbursed_month: Record<Currency, string>;
    rejected_month: number;
    created_by_month: MonthTotal[];
    created_month: number;
    disbursed_by_month: MonthAmounts[];
    open_reviews_by_type: ReviewTypeCount[];
    external?: ExternalStats;
};

const DAY_MS = 86_400_000;

/** `2026-03` becomes `03-2026`, the month format used on screen. */
export function formatMonth(month: string): string {
    const [year, number] = month.split('-');

    return `${number}-${year}`;
}

/** The two-digit month number of `2026-03`. */
export function monthNumber(month: string): string {
    return month.split('-')[1] ?? '';
}

/** Whole days between an ISO instant and now, never negative. */
export function ageInDays(
    value: string | null | undefined,
    now: Date = new Date(),
): number | null {
    const time = value ? new Date(value).getTime() : Number.NaN;

    return Number.isNaN(time)
        ? null
        : Math.max(0, Math.floor((now.getTime() - time) / DAY_MS));
}

/** The share of `value` in `max`, as a percentage from 0 to 100. */
export function percentOf(value: number, max: number): number {
    return max > 0 ? Math.min(100, (value / max) * 100) : 0;
}

/** Rounds a maximum up to 1, 2, 5 or 10 times a power of ten, for an axis. */
export function niceMax(max: number): number {
    if (max <= 0) {
        return 1;
    }

    const magnitude = 10 ** Math.floor(Math.log10(max));
    const step = [1, 2, 5, 10].find((s) => s * magnitude >= max) ?? 10;

    return step * magnitude;
}

/** True when no value of the series is above zero. */
export function isEmptySeries(values: number[]): boolean {
    return values.every((value) => !(value > 0));
}
