import { ChartTable } from '@/components/charts/chart-table';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';

export type Slice = {
    key: string;
    label: string;
    value: number;
    /** A Tailwind `stroke-*` class with its dark variant. */
    strokeClassName: string;
    /** The matching `bg-*` class for the legend swatch. */
    swatchClassName: string;
};

type Props = { caption: string; slices: Slice[] };

const RADIUS = 48;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;
const GAP = 2;

/** A donut with its legend. The legend names every slice, so colour is never the only signal. */
export function DonutChart({ caption, slices }: Props) {
    const total = slices.reduce((sum, slice) => sum + slice.value, 0);
    const gap = slices.filter((slice) => slice.value > 0).length > 1 ? GAP : 0;
    const starts = slices.map((_, index) =>
        slices
            .slice(0, index)
            .reduce((sum, slice) => sum + (slice.value / total) * CIRCUMFERENCE, 0),
    );

    return (
        <figure className="flex flex-col items-center gap-5 sm:flex-row">
            <div aria-hidden="true" className="relative size-36 shrink-0">
                <svg viewBox="0 0 120 120" className="size-full -rotate-90">
                    <circle
                        cx="60"
                        cy="60"
                        r={RADIUS}
                        fill="none"
                        strokeWidth="14"
                        className="stroke-muted"
                    />
                    {slices.map((slice, index) => {
                        const length = (slice.value / total) * CIRCUMFERENCE;
                        const start = starts[index];

                        return slice.value > 0 ? (
                            <circle
                                key={slice.key}
                                cx="60"
                                cy="60"
                                r={RADIUS}
                                fill="none"
                                strokeWidth="14"
                                strokeDasharray={`${Math.max(length - gap, 0.5)} ${CIRCUMFERENCE}`}
                                strokeDashoffset={-start}
                                className={slice.strokeClassName}
                            />
                        ) : null;
                    })}
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center">
                    <bdi dir="ltr" className="text-xl font-bold tabular-nums">
                        {formatNumber(total)}
                    </bdi>
                    <span className="text-xs text-muted-foreground">
                        دراسة
                    </span>
                </div>
            </div>
            <ul aria-hidden="true" className="flex w-full flex-col gap-2">
                {slices.map((slice) => (
                    <li
                        key={slice.key}
                        className="flex items-center gap-2 text-sm"
                    >
                        <span
                            className={cn(
                                'size-3 shrink-0 rounded-sm',
                                slice.swatchClassName,
                            )}
                        />
                        <span className="flex-1">{slice.label}</span>
                        <bdi dir="ltr" className="font-medium tabular-nums">
                            {formatNumber(slice.value)}
                        </bdi>
                        <bdi
                            dir="ltr"
                            className="w-12 text-end text-xs text-muted-foreground tabular-nums"
                        >
                            {Math.round((slice.value / total) * 100)}%
                        </bdi>
                    </li>
                ))}
            </ul>
            <ChartTable
                caption={caption}
                headers={['الحالة', 'العدد']}
                rows={slices.map((slice) => [
                    slice.label,
                    formatNumber(slice.value),
                ])}
            />
        </figure>
    );
}
