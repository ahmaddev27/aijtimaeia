import { Link } from '@inertiajs/react';
import { ChevronDown, Info } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { formatNumber } from '@/lib/format';
import { percent, progress, statusTotal } from '@/lib/quality-report';
import type { CountRow, ReviewRow, Tone } from '@/lib/quality-report';
import { cn } from '@/lib/utils';

const TONE_SOFT: Record<Tone, string> = {
    good: 'bg-primary/10 text-primary',
    warning: 'bg-amber-100 text-amber-900 dark:bg-amber-400/15 dark:text-amber-300',
    danger: 'bg-destructive/10 text-destructive',
    neutral: 'bg-muted text-muted-foreground',
};

/** The hover of a linked badge: the badge's own one is nearly black, which hides these dark texts. */
const TONE_HOVER: Record<Tone, string> = {
    good: '[a&]:hover:bg-primary/20',
    warning: '[a&]:hover:bg-amber-200 dark:[a&]:hover:bg-amber-400/25',
    danger: '[a&]:hover:bg-destructive/20',
    neutral: '[a&]:hover:bg-muted-foreground/20',
};

const TONE_BAR: Record<Tone, string> = {
    good: 'bg-primary',
    warning: 'bg-amber-500',
    danger: 'bg-destructive',
    neutral: 'bg-muted-foreground/40',
};

/** A tone for a number that is good news at zero and a to-do above it. */
export const attention = (total: number): Tone =>
    total > 0 ? 'warning' : 'neutral';

function Bar({ value, tone }: { value: number; tone: Tone }) {
    return (
        <div
            role="progressbar"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={value}
            className="h-1.5 w-full overflow-hidden rounded-full bg-muted"
        >
            <div
                className={cn('h-full rounded-full', TONE_BAR[tone])}
                style={{ width: `${value}%` }}
            />
        </div>
    );
}

type KpiProps = {
    label: string;
    value: number;
    tone: Tone;
    icon: LucideIcon;
    /** Smaller and without its icon on a phone, where two tiles share a row. */
    compact?: boolean;
};

/** One number of the summary row: an icon, the figure and a tone. */
export function KpiTile({
    label,
    value,
    tone,
    icon: Icon,
    compact = false,
}: KpiProps) {
    return (
        <div
            className={cn(
                'flex items-center gap-3 rounded-lg border bg-card p-4 text-card-foreground shadow',
                compact && 'max-sm:p-3',
            )}
        >
            <span
                className={cn(
                    'rounded-lg p-2.5',
                    TONE_SOFT[tone],
                    compact && 'max-sm:hidden',
                )}
            >
                <Icon className="size-5" aria-hidden />
            </span>
            <div className="min-w-0">
                <p className="text-sm text-muted-foreground">{label}</p>
                <p className="text-2xl font-bold tabular-nums">
                    {formatNumber(value)}
                </p>
            </div>
        </div>
    );
}

type StatProps = {
    row: CountRow;
    tone: Tone;
    /** The total the share is taken from; no bar without it. */
    whole?: number;
    badge?: string;
};

/** A figure with its tone badge, its share as a thin bar and the link to the list. */
export function StatTile({ row, tone, whole, badge }: StatProps) {
    const share = whole === undefined ? null : percent(row.total, whole);

    return (
        <div className="flex flex-col gap-3 rounded-lg border bg-card p-4 text-card-foreground shadow">
            <div className="flex items-start justify-between gap-2">
                <p className="text-sm font-medium">{row.name}</p>
                {badge && (
                    <Badge className={cn('border-transparent', TONE_SOFT[tone])}>
                        {badge}
                    </Badge>
                )}
            </div>
            <p className="text-2xl font-bold tabular-nums">
                {formatNumber(row.total)}
            </p>
            {share !== null && (
                <div className="space-y-1">
                    <Bar value={share} tone={tone} />
                    <p className="text-xs text-muted-foreground tabular-nums">
                        {share}% من الإجمالي
                    </p>
                </div>
            )}
            {row.href && row.total > 0 && (
                <Link
                    href={row.href}
                    className="inline-flex min-h-11 items-center text-sm text-primary underline-offset-4 hover:underline"
                >
                    عرض أفراد الهيكل
                </Link>
            )}
        </div>
    );
}

const STATUS_TONE: Record<string, Tone> = {
    open: 'warning',
    resolved: 'good',
    dismissed: 'neutral',
};

/** A count as a badge that opens the filtered list; a zero is a muted figure, no badge, no link. */
export function CountBadge({ row }: { row: CountRow }) {
    if (row.total === 0) {
        return <span className="text-muted-foreground tabular-nums">0</span>;
    }

    const tone = STATUS_TONE[row.value] ?? 'neutral';
    const className = cn(
        'border-transparent text-sm tabular-nums max-lg:min-h-11 max-lg:min-w-11',
        TONE_SOFT[tone],
        TONE_HOVER[tone],
    );

    return row.href ? (
        <Badge asChild className={className}>
            <Link href={row.href} aria-label={`${row.name}: ${row.total}`}>
                {formatNumber(row.total)}
            </Link>
        </Badge>
    ) : (
        <Badge className={className}>{formatNumber(row.total)}</Badge>
    );
}

/** The Arabic name of each review status, for the headers and for a status the filter hid. */
const STATUS_LABEL: Record<string, string> = {
    open: 'مفتوحة',
    resolved: 'تمت المعالجة',
    dismissed: 'تم التجاهل',
};

function statusRow(row: ReviewRow, status: string): CountRow {
    return (
        row.statuses.find((item) => item.value === status) ?? {
            value: status,
            name: STATUS_LABEL[status] ?? '—',
            total: statusTotal(row, status),
            href: null,
        }
    );
}

const STATUS_ORDER = ['open', 'resolved', 'dismissed'];

function ProgressCell({ row }: { row: ReviewRow }) {
    const value = progress(row);

    return (
        <div className="flex items-center gap-2">
            <Bar value={value} tone="good" />
            <span className="w-10 text-xs text-muted-foreground tabular-nums">
                {value}%
            </span>
        </div>
    );
}

/** The review types as a table from md up. */
export function ReviewTable({ rows }: { rows: ReviewRow[] }) {
    return (
        <div className="hidden overflow-hidden rounded-lg border md:block">
            <table className="w-full text-sm">
                <thead className="bg-muted text-muted-foreground">
                    <tr>
                        <th className="h-11 px-3 text-start font-medium">
                            النوع
                        </th>
                        {STATUS_ORDER.map((status) => (
                            <th
                                key={status}
                                className="px-3 text-start font-medium"
                            >
                                {STATUS_LABEL[status]}
                            </th>
                        ))}
                        <th className="px-3 text-start font-medium">
                            المجموع
                        </th>
                        <th className="w-48 px-3 text-start font-medium">
                            التقدم
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr
                            key={row.value}
                            className="border-t transition-colors hover:bg-muted/50"
                        >
                            <td className="p-3 font-medium">{row.name}</td>
                            {STATUS_ORDER.map((status) => (
                                <td key={status} className="p-3">
                                    <CountBadge row={statusRow(row, status)} />
                                </td>
                            ))}
                            <td className="p-3 font-bold tabular-nums">
                                {formatNumber(row.total)}
                            </td>
                            <td className="p-3">
                                <ProgressCell row={row} />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** The review types as cards under md, the three badges in one row. */
export function ReviewCards({ rows }: { rows: ReviewRow[] }) {
    return (
        <ul className="space-y-3 md:hidden">
            {rows.map((row) => (
                <li
                    key={row.value}
                    className="space-y-3 rounded-lg border bg-card p-4 shadow"
                >
                    <div className="flex items-center justify-between gap-3">
                        <span className="font-medium">{row.name}</span>
                        <span className="text-sm text-muted-foreground tabular-nums">
                            المجموع: {formatNumber(row.total)}
                        </span>
                    </div>
                    <div className="grid grid-cols-3 gap-2 text-center text-xs text-muted-foreground">
                        {STATUS_ORDER.map((status) => {
                            const item = statusRow(row, status);

                            return (
                                <div
                                    key={status}
                                    className="flex flex-col items-center gap-1"
                                >
                                    <span>{item.name}</span>
                                    <CountBadge row={item} />
                                </div>
                            );
                        })}
                    </div>
                    <ProgressCell row={row} />
                </li>
            ))}
        </ul>
    );
}

/** The types without items fold into one line that opens on click. */
export function EmptyTypes({ rows }: { rows: ReviewRow[] }) {
    if (rows.length === 0) {
        return null;
    }

    return (
        <details className="group rounded-lg border px-4">
            <summary className="flex min-h-11 cursor-pointer items-center justify-between gap-2 text-sm text-muted-foreground">
                <span>أنواع بلا بنود ({formatNumber(rows.length)})</span>
                <ChevronDown
                    aria-hidden
                    className="size-4 transition-transform group-open:rotate-180"
                />
            </summary>
            <ul className="flex flex-wrap gap-2 pb-4">
                {rows.map((row) => (
                    <li key={row.value}>
                        <Badge variant="outline">{row.name}</Badge>
                    </li>
                ))}
            </ul>
        </details>
    );
}

export function ReportNote({ children }: { children: ReactNode }) {
    return (
        <p className="flex items-start gap-2 text-sm text-muted-foreground">
            <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>{children}</span>
        </p>
    );
}
