import { ChartTable } from '@/components/charts/chart-table';
import { niceMax, percentOf } from '@/lib/dashboard-stats';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';

export type Column = {
    key: string;
    /** The short text under the bar. */
    label: string;
    /** The full text in the tooltip and the table. */
    title: string;
    value: number;
    /** The value as shown to people (amounts keep their fraction). */
    display?: string;
};

type Props = {
    caption: string;
    valueHeader: string;
    columns: Column[];
    /** A Tailwind background class for the bars, with its dark variant. */
    barClassName: string;
};

/**
 * Vertical bars drawn with CSS, so the time axis follows the page direction: the oldest month is at the start
 * (on the right in Arabic). One axis, a zero baseline, a rounded data end, a 2px gap and a recessive grid.
 * The picture is hidden from assistive technology; the table next to it carries the same numbers.
 */
export function ColumnChart({
    caption,
    valueHeader,
    columns,
    barClassName,
}: Props) {
    const top = niceMax(Math.max(...columns.map((column) => column.value)));

    return (
        <figure className="flex flex-col gap-1">
            <div aria-hidden="true" className="relative">
                <p className="absolute -top-1 start-0 z-10 text-xs text-muted-foreground tabular-nums">
                    <bdi dir="ltr">{formatNumber(top)}</bdi>
                </p>
                <div className="relative mt-4 h-40 border-b">
                    <div className="absolute inset-x-0 top-0 border-t border-dashed" />
                    <div className="absolute inset-x-0 top-1/2 border-t border-dashed" />
                    <ul className="absolute inset-0 flex items-end gap-0.5">
                        {columns.map((column) => (
                            <ColumnBar
                                key={column.key}
                                column={column}
                                top={top}
                                barClassName={barClassName}
                            />
                        ))}
                    </ul>
                </div>
                <ul className="mt-1 flex gap-0.5">
                    {columns.map((column) => (
                        <li
                            key={column.key}
                            className="flex-1 text-center text-[11px] text-muted-foreground tabular-nums"
                        >
                            <bdi dir="ltr">{column.label}</bdi>
                        </li>
                    ))}
                </ul>
            </div>
            <ChartTable
                caption={caption}
                headers={['الشهر', valueHeader]}
                rows={columns.map((column) => [
                    column.title,
                    column.display ?? formatNumber(column.value),
                ])}
            />
        </figure>
    );
}

function ColumnBar({
    column,
    top,
    barClassName,
}: {
    column: Column;
    top: number;
    barClassName: string;
}) {
    const height = percentOf(column.value, top);

    return (
        <li className="group relative flex h-full flex-1 items-end justify-center">
            <div
                className={cn(
                    'w-full max-w-7 rounded-t-sm transition-opacity duration-150 group-hover:opacity-75',
                    barClassName,
                )}
                style={{
                    height: column.value > 0 ? `max(${height}%, 2px)` : 0,
                }}
            />
            <div className="pointer-events-none absolute inset-x-0 bottom-full z-20 hidden justify-center pb-1 group-hover:flex">
                <span className="w-max rounded-md border bg-popover px-2 py-1 text-xs text-popover-foreground shadow-md">
                    <bdi dir="ltr" className="tabular-nums">
                        {column.title}: {column.display ?? column.value}
                    </bdi>
                </span>
            </div>
        </li>
    );
}
