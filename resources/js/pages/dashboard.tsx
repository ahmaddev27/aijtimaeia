import { Head, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import { index as dataReviewsIndex } from '@/routes/admin/data-reviews';
import type { BreadcrumbItem } from '@/types';
import {
    CreatedPerMonth,
    DisbursedPerMonth,
    GovernorateChart,
    ReviewsChart,
    StatusChart,
} from './dashboard/charts';
import { ExternalStatsSection } from './dashboard/external-stats';
import { NoPermissions } from './dashboard/no-permissions';
import { RecentPendingList } from './dashboard/recent-pending';
import type { RecentPending } from './dashboard/recent-pending';
import { Shortcuts } from './dashboard/shortcuts';
import type { Shortcut } from './dashboard/shortcuts';
import { StatsCards, useStatsAutoRefresh } from './dashboard/stats-cards';
import type { StatsSnapshot } from './dashboard/stats-cards';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'الرئيسية',
        href: dashboard(),
    },
];

type Props = {
    shortcuts: Shortcut[];
    /** Only the sections the user may see; null when there is none. */
    stats: StatsSnapshot | null;
    /** Only for users with disbursements.view. */
    recent_pending: RecentPending[] | null;
};

export default function Dashboard({ shortcuts, stats, recent_pending }: Props) {
    const { auth } = usePage().props;
    const hasNoPermissions = auth.permissions.length === 0;

    useStatsAutoRefresh(stats !== null);

    const reviewsHref = shortcuts.some((s) => s.key === 'data_review.manage')
        ? dataReviewsIndex.url()
        : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الرئيسية" />
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-4 p-4 md:p-6">
                {hasNoPermissions && <NoPermissions />}
                {stats && <StatsCards snapshot={stats} />}
                {stats?.stats.external && (
                    <ExternalStatsSection
                        stats={stats.stats.external}
                        computedAt={stats.meta.computed_at}
                    />
                )}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
                    {stats && (
                        <>
                            <CreatedPerMonth stats={stats.stats} />
                            <DisbursedPerMonth stats={stats.stats} />
                            <StatusChart stats={stats.stats} />
                            <GovernorateChart stats={stats.stats} />
                            <ReviewsChart
                                stats={stats.stats}
                                reviewsHref={reviewsHref}
                            />
                        </>
                    )}
                    {recent_pending && (
                        <RecentPendingList rows={recent_pending} />
                    )}
                    <Shortcuts shortcuts={shortcuts} />
                </div>
            </div>
        </AppLayout>
    );
}
