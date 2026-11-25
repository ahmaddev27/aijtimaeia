import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatAmount, formatNumber } from '@/lib/format';

export type StatsSnapshot = {
    stats: {
        persons: number;
        pending: number;
        disbursed_month: { USD: string; ILS: string };
        rejected_month: number;
    };
    meta: { computed_at: string; data_version: number };
};

const REFRESH_MS = 60_000;

/** Re-reads only the `stats` prop every minute while the page is open. */
export function useStatsAutoRefresh(enabled: boolean): void {
    useEffect(() => {
        if (!enabled) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['stats'] });
        }, REFRESH_MS);

        return () => window.clearInterval(timer);
    }, [enabled]);
}

function formatComputedAt(iso: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Gaza',
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(iso));
}

function StatCard({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <Card className="gap-3 py-5">
            <CardHeader>
                <CardTitle className="text-sm text-muted-foreground">
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="text-2xl font-bold">{children}</CardContent>
        </Card>
    );
}

export function StatsCards({ snapshot }: { snapshot: StatsSnapshot }) {
    const { stats, meta } = snapshot;

    return (
        <section aria-label="الإحصائيات" className="flex flex-col gap-3">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <StatCard title="عدد الأشخاص">{formatNumber(stats.persons)}</StatCard>
                <StatCard title="دراسات قيد الانتظار">
                    {formatNumber(stats.pending)}
                </StatCard>
                <StatCard title="المرفوض هذا الشهر">
                    {formatNumber(stats.rejected_month)}
                </StatCard>
                <StatCard title="المصروف هذا الشهر (دولار)">
                    {formatAmount(Number(stats.disbursed_month.USD), 'USD')}
                </StatCard>
                <StatCard title="المصروف هذا الشهر (شيكل)">
                    {formatAmount(Number(stats.disbursed_month.ILS), 'ILS')}
                </StatCard>
            </div>
            <p className="text-sm text-muted-foreground">
                آخر تحديث: {formatComputedAt(meta.computed_at)}
            </p>
        </section>
    );
}
