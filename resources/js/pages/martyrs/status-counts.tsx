import { Button } from '@/components/ui/button';
import type { Option } from '@/lib/case-study';

export type Counts = {
    open: number;
    pending: number;
    closed: number;
    rejected: number;
};

/** The link states with their totals; pressing one narrows the list, pressing it again clears it. */
export function StatusCounts({
    statuses,
    counts,
    selected,
    onPick,
}: {
    statuses: Option[];
    counts: Counts;
    selected: string;
    onPick: (status: string | null) => void;
}) {
    return (
        <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
            {statuses.map(({ value, label }) => (
                // button-icon-allow: a count tile, the number is its mark.
                <Button
                    key={value}
                    type="button"
                    variant={selected === value ? 'default' : 'outline'}
                    aria-pressed={selected === value}
                    className="h-auto min-h-16 flex-col gap-0 whitespace-normal"
                    onClick={() => onPick(selected === value ? null : value)}
                >
                    <bdi dir="ltr" className="text-lg font-bold tabular-nums">
                        {counts[value as keyof Counts] ?? 0}
                    </bdi>
                    <span className="text-xs">{label}</span>
                </Button>
            ))}
        </div>
    );
}
