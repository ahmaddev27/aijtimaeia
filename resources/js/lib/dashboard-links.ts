import { businessTimeZone } from '@/lib/business-time-zone';
import { index as caseStudies } from '@/routes/case-studies';
import { pending } from '@/routes/disbursements';
import { index as externalCases } from '@/routes/external-cases';
import { index as persons } from '@/routes/persons';

export type MonthPeriod = { date_from: string; date_to: string };

const pad = (value: number): string => String(value).padStart(2, '0');

/**
 * The first and last day of the month the snapshot was computed in, in the business time zone. The stats cut
 * "this month" there, so a link built from the same instant opens the rows the card counted, even when the
 * month turns before the page is refreshed.
 */
export function monthPeriod(
    computedAt: string,
    zone: string = businessTimeZone(),
): MonthPeriod {
    const moment = new Date(computedAt);
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: zone,
        year: 'numeric',
        month: '2-digit',
    }).formatToParts(Number.isNaN(moment.getTime()) ? new Date() : moment);
    const year = Number(parts.find((part) => part.type === 'year')?.value);
    const month = Number(parts.find((part) => part.type === 'month')?.value);
    const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate();

    return {
        date_from: `${year}-${pad(month)}-01`,
        date_to: `${year}-${pad(month)}-${pad(lastDay)}`,
    };
}

/** Every card's target; the dashboard shows a card as a link only when the user holds the target's permission. */
export type DashboardLinks = {
    persons: string;
    personsNeedingReview: string;
    pending: string;
    disbursedMonth: string;
    rejectedMonth: string;
    createdMonth: string;
};

export function dashboardLinks(computedAt: string): DashboardLinks {
    const period = monthPeriod(computedAt);
    const studies = (query: Record<string, string>) =>
        caseStudies({ query: { ...query, ...period } }).url;

    return {
        persons: persons().url,
        personsNeedingReview: persons({ query: { has_open_review: '1' } }).url,
        pending: pending().url,
        disbursedMonth: studies({
            status: 'disbursed',
            date_basis: 'disbursed_at',
        }),
        rejectedMonth: studies({
            status: 'rejected',
            date_basis: 'rejected_at',
        }),
        createdMonth: studies({ date_basis: 'created_at' }),
    };
}

export type ExternalLinks = {
    stage: (status: string) => string;
    disbursedMonth: string;
    rejectedMonth: string;
};

export function externalLinks(computedAt: string): ExternalLinks {
    const period = monthPeriod(computedAt);
    const cases = (query: Record<string, string>) =>
        externalCases({ query: { ...query, ...period } }).url;

    return {
        stage: (status) => externalCases({ query: { status } }).url,
        disbursedMonth: cases({
            status: 'disbursed',
            date_basis: 'disbursed_at',
        }),
        rejectedMonth: cases({
            status: 'rejected',
            date_basis: 'rejected_at',
        }),
    };
}
