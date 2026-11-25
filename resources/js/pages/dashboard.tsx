import { Head } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';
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
    /** Absent for users without reports.view: the server sends no numbers at all. */
    stats: StatsSnapshot | null;
};

export default function Dashboard({ shortcuts, stats }: Props) {
    useStatsAutoRefresh(stats !== null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الرئيسية" />
            <div className="flex flex-col gap-6 p-4">
                {stats && <StatsCards snapshot={stats} />}
                <Shortcuts shortcuts={shortcuts} />
            </div>
        </AppLayout>
    );
}
