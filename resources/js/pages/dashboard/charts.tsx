import { Link } from '@inertiajs/react';
import { BarList } from '@/components/charts/bar-list';
import { ChartCard } from '@/components/charts/chart-card';
import { ColumnChart } from '@/components/charts/column-chart';
import type { Column } from '@/components/charts/column-chart';
import { DonutChart } from '@/components/charts/donut-chart';
import type { Slice } from '@/components/charts/donut-chart';
import {
    formatMonth,
    isEmptySeries,
    monthNumber,
} from '@/lib/dashboard-stats';
import type { DashboardStats } from '@/lib/dashboard-stats';
import { formatAmount, formatNumber } from '@/lib/format';
import type { Currency } from '@/lib/format';

type Stats = Partial<DashboardStats>;

const ACCENT_BAR = 'bg-emerald-700 dark:bg-emerald-400';
const SECOND_BAR = 'bg-sky-700 dark:bg-sky-400';

const CURRENCY_SERIES: { currency: Currency; label: string; bar: string }[] = [
    { currency: 'USD', label: 'دولار', bar: ACCENT_BAR },
    { currency: 'ILS', label: 'شيكل', bar: SECOND_BAR },
];

const STATUS_SLICES = [
    {
        key: 'pending',
        label: 'قيد الانتظار',
        stroke: 'stroke-amber-500 dark:stroke-amber-400',
        swatch: 'bg-amber-500 dark:bg-amber-400',
    },
    {
        key: 'disbursed',
        label: 'تم الصرف',
        stroke: 'stroke-emerald-600 dark:stroke-emerald-400',
        swatch: 'bg-emerald-600 dark:bg-emerald-400',
    },
    {
        key: 'rejected',
        label: 'مرفوضة',
        stroke: 'stroke-red-600 dark:stroke-red-400',
        swatch: 'bg-red-600 dark:bg-red-400',
    },
] as const;

function periodOf(months: { month: string }[]): string {
    const first = months[0]?.month;
    const last = months[months.length - 1]?.month;

    return first && last
        ? `آخر 12 شهراً: من ${formatMonth(first)} إلى ${formatMonth(last)}`
        : 'آخر 12 شهراً';
}

export function CreatedPerMonth({ stats }: { stats: Stats }) {
    const months = stats.created_by_month;

    if (!months) {
        return null;
    }

    const columns: Column[] = months.map((row) => ({
        key: row.month,
        label: monthNumber(row.month),
        title: formatMonth(row.month),
        value: row.total,
    }));

    return (
        <ChartCard
            title="دراسات الحالة المنشأة شهرياً"
            description={periodOf(months)}
            empty={isEmptySeries(columns.map((c) => c.value))}
            className="lg:col-span-6"
        >
            <ColumnChart
                caption="عدد دراسات الحالة المنشأة في كل شهر"
                valueHeader="العدد"
                columns={columns}
                barClassName={ACCENT_BAR}
            />
        </ChartCard>
    );
}

/** One panel per currency, on the same months: amounts of different currencies are never put on one axis. */
export function DisbursedPerMonth({ stats }: { stats: Stats }) {
    const months = stats.disbursed_by_month;

    if (!months) {
        return null;
    }

    const allValues = months.flatMap((row) => [
        Number(row.USD),
        Number(row.ILS),
    ]);

    return (
        <ChartCard
            title="المبالغ المصروفة شهرياً"
            description={periodOf(months)}
            empty={isEmptySeries(allValues)}
            className="lg:col-span-6"
        >
            <div className="flex flex-col gap-5">
                {CURRENCY_SERIES.map(({ currency, label, bar }) => (
                    <div key={currency} className="flex flex-col gap-1">
                        <p className="flex items-center gap-2 text-sm font-medium">
                            <span
                                aria-hidden="true"
                                className={`size-3 rounded-sm ${bar}`}
                            />
                            {label}
                        </p>
                        <ColumnChart
                            caption={`المبالغ المصروفة بال${label} في كل شهر`}
                            valueHeader={`المبلغ (${label})`}
                            barClassName={bar}
                            columns={months.map((row) => ({
                                key: row.month,
                                label: monthNumber(row.month),
                                title: formatMonth(row.month),
                                value: Number(row[currency]),
                                display: formatAmount(
                                    Number(row[currency]),
                                    currency,
                                ),
                            }))}
                        />
                    </div>
                ))}
            </div>
        </ChartCard>
    );
}

export function StatusChart({ stats }: { stats: Stats }) {
    const counts = stats.by_status;

    if (!counts) {
        return null;
    }

    const slices: Slice[] = STATUS_SLICES.map((status) => ({
        key: status.key,
        label: status.label,
        value: counts[status.key],
        strokeClassName: status.stroke,
        swatchClassName: status.swatch,
    }));

    return (
        <ChartCard
            title="الدراسات حسب الحالة"
            description="كل الدراسات"
            empty={isEmptySeries(slices.map((s) => s.value))}
            className="lg:col-span-4"
        >
            <DonutChart caption="عدد الدراسات حسب الحالة" slices={slices} />
        </ChartCard>
    );
}

export function GovernorateChart({ stats }: { stats: Stats }) {
    const rows = stats.persons_by_governorate;

    if (!rows) {
        return null;
    }

    return (
        <ChartCard
            title="الهيكل حسب المحافظة"
            description="الأعلى عدداً"
            empty={rows.length === 0}
            className="lg:col-span-4"
        >
            <BarList
                caption="عدد أفراد الهيكل في كل محافظة"
                valueHeader="العدد"
                barClassName={ACCENT_BAR}
                rows={rows.map((row) => ({
                    key: String(row.id),
                    label: row.name,
                    value: row.total,
                }))}
            />
        </ChartCard>
    );
}

export function ReviewsChart({
    stats,
    reviewsHref,
}: {
    stats: Stats;
    reviewsHref: string | null;
}) {
    const rows = stats.open_reviews_by_type;

    if (!rows) {
        return null;
    }

    return (
        <ChartCard
            title="مراجعات البيانات المفتوحة"
            description={`${formatNumber(rows.reduce((sum, row) => sum + row.total, 0))} مراجعة مفتوحة`}
            empty={rows.length === 0}
            className="lg:col-span-4"
            action={
                reviewsHref && (
                    <Link
                        href={reviewsHref}
                        className="flex min-h-11 items-center text-sm font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        مراجعة البيانات
                    </Link>
                )
            }
        >
            <BarList
                caption="عدد المراجعات المفتوحة حسب النوع"
                valueHeader="العدد"
                barClassName={ACCENT_BAR}
                rows={rows.map((row) => ({
                    key: row.type,
                    label: row.label,
                    value: row.total,
                }))}
            />
        </ChartCard>
    );
}
