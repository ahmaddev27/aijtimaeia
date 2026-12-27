import { formatNumber } from '@/lib/format';
import { STATUS_LABELS } from '@/lib/saved-lists';
import type { RowStatus } from '@/lib/saved-lists';
import { cn } from '@/lib/utils';

type Props = {
    counts: Record<RowStatus, number> & { rows: number };
    value: string | null;
    onChange: (status: RowStatus | null) => void;
};

const STATUSES = Object.keys(STATUS_LABELS) as RowStatus[];

/** The counts of the list are also how its rows are filtered. */
export function StatusFilters({ counts, value, onChange }: Props) {
    const items = [
        { status: null, label: 'كل الأسطر', count: counts.rows },
        ...STATUSES.map((status) => ({
            status,
            label: STATUS_LABELS[status],
            count: counts[status],
        })),
    ];

    return (
        <div
            role="group"
            aria-label="الحالة"
            className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5"
        >
            {items.map(({ status, label, count }) => (
                <button
                    key={label}
                    type="button"
                    aria-pressed={value === status}
                    className={cn(
                        'min-h-11 rounded-lg border bg-card p-3 text-start text-card-foreground outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring',
                        value === status &&
                            'border-primary ring-1 ring-primary',
                    )}
                    onClick={() => onChange(status)}
                >
                    <span className="block text-sm text-muted-foreground">
                        {label}
                    </span>
                    <span className="block text-xl font-bold tabular-nums">
                        {formatNumber(count)}
                    </span>
                </button>
            ))}
        </div>
    );
}
