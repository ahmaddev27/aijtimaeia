import { BanknoteIcon, HeartHandshakeIcon, XCircleIcon } from 'lucide-react';
import { externalLinks } from '@/lib/dashboard-links';
import type { ExternalStats } from '@/lib/dashboard-stats';
import { formatAmount } from '@/lib/format';
import type { Currency } from '@/lib/format';
import { Figure, StatCard, useCan } from './stats-cards';

/** The stages a humanitarian case waits in, in the order it goes through them. */
const STAGES = [
    { key: 'governorate_approved', title: 'حالات معتمدة لم تدخل كشفاً' },
    { key: 'in_batch', title: 'حالات داخل كشف' },
] as const;

function total(stats: ExternalStats, currency: Currency): string {
    return formatAmount(Number(stats.disbursed_month[currency] ?? 0), currency);
}

/** The humanitarian cases in a section of their own: never added to the structure's studies, each currency apart. */
export function ExternalStatsSection({
    stats,
    computedAt,
}: {
    stats: ExternalStats;
    computedAt: string;
}) {
    const can = useCan();
    const links = externalLinks(computedAt);
    const open = can('external_cases.view');

    return (
        <section
            aria-label="الحالات الإنسانية"
            className="flex flex-col gap-3"
        >
            <h2 className="text-base font-bold">حالات إنسانية</h2>
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {STAGES.map((stage) => (
                    <StatCard
                        key={stage.key}
                        title={stage.title}
                        icon={HeartHandshakeIcon}
                        href={open ? links.stage(stage.key) : undefined}
                        linkLabel={`عرض ${stage.title}`}
                    >
                        <Figure value={stats.by_status[stage.key] ?? 0} />
                    </StatCard>
                ))}
                <StatCard
                    title="المصروف هذا الشهر"
                    icon={BanknoteIcon}
                    className="col-span-2 sm:col-span-1"
                    href={open ? links.disbursedMonth : undefined}
                    linkLabel="عرض المصروف هذا الشهر للحالات الإنسانية"
                >
                    <ul className="flex flex-col gap-1">
                        {(['USD', 'ILS'] as const).map((currency) => (
                            <li key={currency}>
                                <bdi
                                    dir="ltr"
                                    className="text-xl font-bold tabular-nums"
                                >
                                    {total(stats, currency)}
                                </bdi>
                            </li>
                        ))}
                    </ul>
                </StatCard>
                <StatCard
                    title="المرفوض هذا الشهر"
                    icon={XCircleIcon}
                    href={open ? links.rejectedMonth : undefined}
                    linkLabel="عرض المرفوض هذا الشهر للحالات الإنسانية"
                >
                    <Figure value={stats.rejected_month} />
                </StatCard>
            </div>
        </section>
    );
}
