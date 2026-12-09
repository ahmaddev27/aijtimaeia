import { Link, router, usePage } from '@inertiajs/react';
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
import { businessTimeZone } from '@/lib/business-time-zone';
import { dashboardLinks } from '@/lib/dashboard-links';
import type { DashboardLinks } from '@/lib/dashboard-links';
import { ageInDays } from '@/lib/dashboard-stats';
import type { DashboardStats } from '@/lib/dashboard-stats';
import { formatAmount, formatDateTime, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';

export type StatsSnapshot = {
    stats: Partial<DashboardStats>;
    meta: { computed_at: string; data_version: number };
};

const REFRESH_MS = 60_000;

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
    /** Where the whole card goes; absent when the user may not open the list behind it. */
    href?: string;
    /** The accessible name of the link, e.g. «عرض الدراسات قيد الانتظار». */
    linkLabel?: string;
};

const CARD_LINK =
    'cursor-pointer transition-colors hover:border-primary/50 hover:bg-accent/40';

/** The title becomes the link and stretches over the card, so a link inside (the badge) is never nested in an anchor. */
function TitleLink({
    href,
    label,
    children,
}: {
    href: string;
    label?: string;
    children: React.ReactNode;
}) {
    return (
        <Link
            href={href}
            aria-label={label}
            className="rounded-lg outline-none after:absolute after:inset-0 after:rounded-lg focus-visible:after:ring-2 focus-visible:after:ring-ring"
        >
            {children}
        </Link>
    );
}

/** A badge that opens its own list; it sits above the card's stretched link. */
export function BadgeLink({
    href,
    label,
    children,
}: {
    href?: string;
    label: string;
    children: React.ReactNode;
}) {
    if (href === undefined) {
        return <>{children}</>;
    }

    return (
        <Link
            href={href}
            aria-label={label}
            className="relative z-10 max-w-full rounded-md underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
        >
            {children}
        </Link>
    );
}

export function StatCard({
    title,
    icon: Icon,
    children,
    badge,
    className,
    href,
    linkLabel,
}: CardProps) {
    return (
        <Card
            className={cn(
                'relative gap-2 py-3 md:gap-3 md:py-5',
                href !== undefined && CARD_LINK,
                className,
            )}
        >
            <CardHeader className="flex-row items-center justify-between gap-2 px-3 md:px-6">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                    {href === undefined ? (
                        title
                    ) : (
                        <TitleLink href={href} label={linkLabel}>
                            {title}
                        </TitleLink>
                    )}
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

/** True when the signed-in user holds the permission; the server guards every route anyway. */
export function useCan(): (permission: string) => boolean {
    const { auth } = usePage().props;

    return (permission) => auth.permissions.includes(permission);
}

export function Figure({ value }: { value: number }) {
    return (
        <bdi dir="ltr" className="text-3xl font-bold tabular-nums">
            {formatNumber(value)}
        </bdi>
    );
}

type CardLinks = {
    links: DashboardLinks;
    can: (permission: string) => boolean;
};

function PersonsCard({
    stats,
    links,
    can,
}: { stats: Partial<DashboardStats> } & CardLinks) {
    const review = stats.persons_needing_review ?? 0;
    const open = can('persons.view');

    return (
        <StatCard
            title="الهيكل"
            icon={UsersIcon}
            href={open ? links.persons : undefined}
            linkLabel="عرض قائمة الهيكل"
            badge={
                <BadgeLink
                    href={
                        open && review > 0
                            ? links.personsNeedingReview
                            : undefined
                    }
                    label={`عرض ${formatNumber(review)} بحاجة مراجعة`}
                >
                    <Badge
                        variant={review > 0 ? 'danger' : 'neutral'}
                        className="max-w-full whitespace-normal"
                    >
                        {review > 0
                            ? `${formatNumber(review)} بحاجة مراجعة`
                            : 'لا توجد حالات بحاجة مراجعة'}
                    </Badge>
                </BadgeLink>
            }
        >
            <Figure value={stats.persons ?? 0} />
        </StatCard>
    );
}

function PendingCard({
    stats,
    links,
    can,
}: { stats: Partial<DashboardStats> } & CardLinks) {
    const age = ageInDays(stats.oldest_pending_at);

    return (
        <StatCard
            title="دراسات قيد الانتظار"
            icon={ClockIcon}
            href={can('disbursements.view') ? links.pending : undefined}
            linkLabel="عرض الدراسات قيد الانتظار"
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

function DisbursedCard({
    stats,
    links,
    can,
}: { stats: Partial<DashboardStats> } & CardLinks) {
    const month = stats.disbursed_month;

    return (
        <StatCard
            title="المصروف هذا الشهر"
            icon={BanknoteIcon}
            className="col-span-2 sm:col-span-1"
            href={can('case_studies.view') ? links.disbursedMonth : undefined}
            linkLabel="عرض المصروف هذا الشهر"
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
    const can = useCan();
    const links = dashboardLinks(meta.computed_at);
    const studies = can('case_studies.view');

    return (
        <section aria-label="الإحصائيات" className="flex flex-col gap-3">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-5">
                {stats.persons !== undefined && (
                    <PersonsCard stats={stats} links={links} can={can} />
                )}
                {stats.pending !== undefined && (
                    <PendingCard stats={stats} links={links} can={can} />
                )}
                {stats.disbursed_month !== undefined && (
                    <DisbursedCard stats={stats} links={links} can={can} />
                )}
                {stats.rejected_month !== undefined && (
                    <StatCard
                        title="المرفوض هذا الشهر"
                        icon={XCircleIcon}
                        href={studies ? links.rejectedMonth : undefined}
                        linkLabel="عرض المرفوض هذا الشهر"
                    >
                        <Figure value={stats.rejected_month} />
                    </StatCard>
                )}
                {stats.created_month !== undefined && (
                    <StatCard
                        title="دراسات هذا الشهر"
                        icon={FilePlus2Icon}
                        href={studies ? links.createdMonth : undefined}
                        linkLabel="عرض دراسات هذا الشهر"
                    >
                        <Figure value={stats.created_month} />
                    </StatCard>
                )}
            </div>
            <p className="text-sm text-muted-foreground">
                آخر تحديث:{' '}
                <bdi dir="ltr">
                    {formatDateTime(meta.computed_at, businessTimeZone())}
                </bdi>
            </p>
        </section>
    );
}
