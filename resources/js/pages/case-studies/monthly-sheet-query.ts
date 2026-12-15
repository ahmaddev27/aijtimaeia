import { MONTH_NAMES } from '@/lib/date-calendar';

export const EARLIEST_YEAR = 2000;

export type SheetChoice = {
    year: number;
    month: number;
    status: string;
    governorate: string;
    sender: string;
};

/** The year and month (1-12) of a `Y-m-d` date, such as the business-zone today. */
export function monthOf(iso: string): { year: number; month: number } {
    return { year: Number(iso.slice(0, 4)), month: Number(iso.slice(5, 7)) };
}

/** A future month cannot be chosen: in the current year the list stops at the current month. */
export function monthOptions(
    year: number,
    now: { year: number; month: number },
) {
    const last = year >= now.year ? now.month : 12;

    return MONTH_NAMES.slice(0, last).map((label, index) => ({
        value: String(index + 1),
        label,
    }));
}

export function yearOptions(now: { year: number }) {
    return Array.from({ length: now.year - EARLIEST_YEAR + 1 }, (_, index) => {
        const year = String(now.year - index);

        return { value: year, label: year };
    });
}

/** Moving to the current year with a later month than today's falls back to today's month. */
export function clampMonth(
    year: number,
    month: number,
    now: { year: number; month: number },
): number {
    return year >= now.year ? Math.min(month, now.month) : month;
}

/** The query of `exports/case_study_contact_sheet`: the month as `Y-m`, and only the filters that are set. */
export function sheetQuery(choice: SheetChoice): Record<string, string> {
    const query: Record<string, string> = {
        month: `${choice.year}-${String(choice.month).padStart(2, '0')}`,
    };

    if (choice.status) {
        query.status = choice.status;
    }

    if (choice.governorate) {
        query.governorate_id = choice.governorate;
    }

    if (choice.sender) {
        query.sender = choice.sender;
    }

    return query;
}
