// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resetInertia, setPageProps } from '@/test/inertia';
import '@/test/dom';
import { ExternalStatsSection } from './external-stats';
import { StatsCards } from './stats-cards';
import type { StatsSnapshot } from './stats-cards';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

const COMPUTED_AT = '2026-03-15T10:00:00+00:00';

const snapshot: StatsSnapshot = {
    meta: { computed_at: COMPUTED_AT, data_version: 1 },
    stats: {
        persons: 120,
        persons_needing_review: 4,
        pending: 7,
        oldest_pending_at: null,
        disbursed_month: { USD: '100.00', ILS: '50.00' },
        rejected_month: 3,
        created_month: 9,
    },
};

const ALL = [
    'persons.view',
    'disbursements.view',
    'case_studies.view',
    'reports.view',
    'external_cases.view',
];

/** The parsed target of the link with this accessible name. */
function target(name: string): URL {
    const href = screen.getByRole('link', { name }).getAttribute('href') ?? '';

    return new URL(href, 'http://localhost');
}

beforeEach(() => {
    resetInertia();
    document.head.innerHTML =
        '<meta name="business-timezone" content="Europe/Bucharest">';
});
afterEach(() => {
    cleanup();
    document.head.innerHTML = '';
});

describe('StatsCards links', () => {
    it('opens every list with the filters its card counts by', () => {
        setPageProps({ auth: { permissions: ALL } });
        render(<StatsCards snapshot={snapshot} />);

        expect(target('عرض قائمة الهيكل').pathname).toBe('/persons');
        expect(target('عرض 4 بحاجة مراجعة').search).toBe(
            '?has_open_review=1',
        );
        expect(target('عرض الدراسات قيد الانتظار').pathname).toBe(
            '/disbursements/pending',
        );

        const disbursed = target('عرض المصروف هذا الشهر');
        expect(disbursed.pathname).toBe('/case-studies');
        expect(Object.fromEntries(disbursed.searchParams)).toEqual({
            status: 'disbursed',
            date_basis: 'disbursed_at',
            date_from: '2026-03-01',
            date_to: '2026-03-31',
        });
        expect(
            Object.fromEntries(
                target('عرض المرفوض هذا الشهر').searchParams,
            ),
        ).toEqual({
            status: 'rejected',
            date_basis: 'rejected_at',
            date_from: '2026-03-01',
            date_to: '2026-03-31',
        });
        expect(
            Object.fromEntries(target('عرض دراسات هذا الشهر').searchParams),
        ).toEqual({
            date_basis: 'created_at',
            date_from: '2026-03-01',
            date_to: '2026-03-31',
        });
    });

    it('cuts the month in the business zone, so the first moment of the month already belongs to it', () => {
        setPageProps({ auth: { permissions: ALL } });
        render(
            <StatsCards
                snapshot={{
                    ...snapshot,
                    meta: {
                        ...snapshot.meta,
                        computed_at: '2026-02-28T22:30:00+00:00',
                    },
                }}
            />,
        );

        expect(
            target('عرض دراسات هذا الشهر').searchParams.get('date_from'),
        ).toBe('2026-03-01');
    });

    it('never nests one link in another', () => {
        setPageProps({ auth: { permissions: ALL } });
        const { container } = render(<StatsCards snapshot={snapshot} />);

        expect(container.querySelectorAll('a a')).toHaveLength(0);
    });

    it('renders plain cards, with no link at all, without the list permissions', () => {
        setPageProps({ auth: { permissions: ['reports.view'] } });
        render(<StatsCards snapshot={snapshot} />);

        expect(screen.queryAllByRole('link')).toHaveLength(0);
        expect(screen.getByText('المرفوض هذا الشهر')).toBeTruthy();
        expect(screen.getByText('4 بحاجة مراجعة')).toBeTruthy();
    });

    it('links only the cards whose own permission the user holds', () => {
        setPageProps({ auth: { permissions: ['disbursements.view'] } });
        render(<StatsCards snapshot={snapshot} />);

        expect(screen.getAllByRole('link')).toHaveLength(1);
        expect(target('عرض الدراسات قيد الانتظار').pathname).toBe(
            '/disbursements/pending',
        );
    });

    it('leaves the review badge plain when nothing needs review', () => {
        setPageProps({ auth: { permissions: ALL } });
        render(
            <StatsCards
                snapshot={{
                    ...snapshot,
                    stats: { ...snapshot.stats, persons_needing_review: 0 },
                }}
            />,
        );

        expect(
            screen.queryByRole('link', { name: 'عرض 0 بحاجة مراجعة' }),
        ).toBeNull();
    });
});

describe('ExternalStatsSection links', () => {
    const external = {
        by_status: { governorate_approved: 2, in_batch: 1 },
        disbursed_month: { USD: '10.00', ILS: '0.00' },
        rejected_month: 1,
    };

    it('opens the stage lists and the month lists of the humanitarian cases', () => {
        setPageProps({ auth: { permissions: ['external_cases.view'] } });
        render(
            <ExternalStatsSection stats={external} computedAt={COMPUTED_AT} />,
        );

        expect(
            Object.fromEntries(
                target('عرض حالات معتمدة لم تدخل كشفاً').searchParams,
            ),
        ).toEqual({ status: 'governorate_approved' });
        expect(
            Object.fromEntries(
                target('عرض المصروف هذا الشهر للحالات الإنسانية').searchParams,
            ),
        ).toEqual({
            status: 'disbursed',
            date_basis: 'disbursed_at',
            date_from: '2026-03-01',
            date_to: '2026-03-31',
        });
        expect(
            target('عرض المرفوض هذا الشهر للحالات الإنسانية').pathname,
        ).toBe('/external-cases');
    });

    it('renders plain cards without the humanitarian list permission', () => {
        setPageProps({ auth: { permissions: ['persons.view'] } });
        render(
            <ExternalStatsSection stats={external} computedAt={COMPUTED_AT} />,
        );

        expect(screen.queryAllByRole('link')).toHaveLength(0);
    });
});
