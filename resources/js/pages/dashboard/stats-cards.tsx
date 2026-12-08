import { router } from '@inertiajs/react';
import {
    BanknoteIcon,
    ClockIcon,
    FilePlus2Icon,
    UsersIcon,
    XCircleIcon,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect } from 'react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { ageInDays } from '@/lib/dashboard-stats';
import type { DashboardStats } from '@/lib/dashboard-stats';
import { formatAmount, formatDateTime, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';

export type StatsSnapshot = {
    stats: Partial<DashboardStats>;
    meta: { computed_at: string; data_version: number };
};

const REFRESH_MS = 60_000;
const DISPLAY_TIME_ZONE = 'Asia/Gaza';

/** Re-reads only the `stats` prop every minute while the tab is visible, and once when it comes back. */
export function useStatsAutoRefresh(enabled: boolean): void {
    useEffect(() => {
        if (!enabled) {
            return;
        }

        const refresh = () => router.reload({ only: ['stats'] });
        const timer = window.setInterval(() => {
            if (!document.hidden) {
                refresh();
            }
        }, REFRESH_MS);
        const catchUp = () => {
            if (!document.hidden) {
                refresh();
            }
        };

        document.addEventListener('visibilitychange', catchUp);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', catchUp);
        };
    }, [enabled]);
}

type CardProps = {
    title: string;
    icon: LucideIcon;
    children: React.ReactNode;
    badge?: React.ReactNode;
    className?: string;
};

export function StatCard({
    title,
    icon: Icon,
    children,
    badge,
    className,
}: CardProps) {
    return (
        <Card className={cn('gap-2 py-3 md:gap-3 md:py-5', className)}>
            <CardHeader className="flex-row items-center justify-between gap-2 px-3 md:px-6">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                    {title}
                </CardTitle>
                <span className="flex size-9 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                    <Icon className="size-5" aria-hidden="true" />
                </span>
            </CardHeader>
            <CardContent className="flex flex-col items-start gap-2 px-3 md:px-6">
                {children}
                {badge}
            </CardContent>
        </Card>
    );
}

export function Figure({ value }: { value: number }) {
    return (
        <bdi dir="ltr" className="text-3xl font-bold tabular-nums">
            {formatNumber(value)}
        </bdi>
    );
}

function PersonsCard({ stats }: { stats: Partial<DashboardStats> }) {
    const review = stats.persons_needing_review ?? 0;

    return (
        <StatCard
            title="الهيكل"
            icon={UsersIcon}
            badge={
                <Badge
                    variant={review > 0 ? 'danger' : 'neutral'}
                    className="max-w-full whitespace-normal"
                >
                    {review > 0
                        ? `${formatNumber(review)} بحاجة مراجعة`
                        : 'لا توجد حالات بحاجة مراجعة'}
                </Badge>
            }
        >
            <Figure value={stats.persons ?? 0} />
        </StatCard>
    );
}

function PendingCard({ stats }: { stats: Partial<DashboardStats> }) {
    const age = ageInDays(stats.oldest_pending_at);

    return (
        <StatCard
            title="دراسات قيد الانتظار"
            icon={ClockIcon}
            badge={
                age === null ? (
                    <Badge
                        variant="neutral"
                        className="max-w-full whitespace-normal"
                    >
                        لا توجد دراسات معلقة
                    </Badge>
                ) : (
                    <Badge variant="warning">
                        الأقدم منذ{' '}
                        <bdi dir="ltr" className="tabular-nums">
                            {formatNumber(age)}
                        </bdi>{' '}
                        يوم
                    </Badge>
                )
            }
        >
            <Figure value={stats.pending ?? 0} />
        </StatCard>
    );
}

function DisbursedCard({ stats }: { stats: Partial<DashboardStats> }) {
    const month = stats.disbursed_month;

    return (
        <StatCard
            title="المصروف هذا الشهر"
            icon={BanknoteIcon}
            className="col-span-2 sm:col-span-1"
        >
            <ul className="flex flex-col gap-1">
                {(['USD', 'ILS'] as const).map((currency) => (
                    <li key={currency}>
                        <bdi dir="ltr" className="text-xl font-bold tabular-nums">
                            {formatAmount(Number(month?.[currency] ?? 0), currency)}
                        </bdi>
                    </li>
                ))}
            </ul>
        </StatCard>
    );
}

export function StatsCards({ snapshot }: { snapshot: StatsSnapshot }) {
    const { stats, meta } = snapshot;

    return (
        <section aria-label="الإحصائيات" className="flex flex-col gap-3">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-5">
                {stats.persons !== undefined && <PersonsCard stats={stats} />}
                {stats.pending !== undefined && <PendingCard stats={stats} />}
                {stats.disbursed_month !== undefined && (
                    <DisbursedCard stats={stats} />
                )}
                {stats.rejected_month !== undefined && (
                    <StatCard title="المرفوض هذا الشهر" icon={XCircleIcon}>
                        <Figure value={stats.rejected_month} />
                    </StatCard>
                )}
                {stats.created_month !== undefined && (
                    <StatCard title="دراسات هذا الشهر" icon={FilePlus2Icon}>
                        <Figure value={stats.created_month} />
                    </StatCard>
                )}
            </div>
            <p className="text-sm text-muted-foreground">
                آخر تحديث:{' '}
                <bdi dir="ltr">
                    {formatDateTime(meta.computed_at, DISPLAY_TIME_ZONE)}
                </bdi>
            </p>
        </section>
    );
}
