import { ChartTable } from '@/components/charts/chart-table';
import { percentOf } from '@/lib/dashboard-stats';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';

export type BarRow = { key: string; label: string; value: number };

type Props = {
    caption: string;
    valueHeader: string;
    rows: BarRow[];
    barClassName: string;
};

/** Horizontal bars: the label on the start side, the bar, then the number. Sorted by the caller. */
export function BarList({ caption, valueHeader, rows, barClassName }: Props) {
    const max = Math.max(...rows.map((row) => row.value));

    return (
        <figure>
            <ul aria-hidden="true" className="flex flex-col gap-3">
                {rows.map((row) => (
                    <li key={row.key} className="flex flex-col gap-1">
                        <div className="flex items-baseline justify-between gap-3 text-sm">
                            <span className="truncate">{row.label}</span>
                            <bdi dir="ltr" className="font-medium tabular-nums">
                                {formatNumber(row.value)}
                            </bdi>
                        </div>
                        <div className="h-2 rounded-full bg-muted">
                            <div
                                className={cn(
                                    'h-2 rounded-full transition-[width] duration-200',
                                    barClassName,
                                )}
                                style={{
                                    width: `${percentOf(row.value, max)}%`,
                                }}
                            />
                        </div>
                    </li>
                ))}
            </ul>
            <ChartTable
                caption={caption}
                headers={['البند', valueHeader]}
                rows={rows.map((row) => [row.label, formatNumber(row.value)])}
            />
        </figure>
    );
}
