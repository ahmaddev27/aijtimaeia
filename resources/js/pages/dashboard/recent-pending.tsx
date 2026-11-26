import { Link } from '@inertiajs/react';
import { ChartCard } from '@/components/charts/chart-card';
import { formatAmount, formatDate } from '@/lib/format';
import type { Currency } from '@/lib/format';

export type RecentPending = {
    id: number;
    outgoing_number: string;
    name: string;
    letter_date: string;
    amount: string;
    currency: Currency;
    href: string;
};

/** The newest pending studies; each row opens the card in «الاعتماد والصرف». */
export function RecentPendingList({ rows }: { rows: RecentPending[] }) {
    return (
        <ChartCard
            title="آخر الدراسات قيد الانتظار"
            description="الأحدث أولاً"
            empty={rows.length === 0}
            className="lg:col-span-7"
        >
            <ul className="flex flex-col divide-y">
                {rows.map((row) => (
                    <li key={row.id}>
                        <Link
                            href={row.href}
                            className="flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-md py-2 transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <span className="flex min-w-0 flex-col">
                                <bdi
                                    dir="ltr"
                                    className="text-start font-bold tabular-nums"
                                >
                                    {row.outgoing_number}
                                </bdi>
                                <span className="truncate text-sm text-muted-foreground">
                                    {row.name || '—'}
                                </span>
                            </span>
                            <span className="flex flex-col items-end">
                                <bdi dir="ltr" className="font-medium tabular-nums">
                                    {formatAmount(
                                        Number(row.amount),
                                        row.currency,
                                    )}
                                </bdi>
                                <bdi
                                    dir="ltr"
                                    className="text-xs text-muted-foreground tabular-nums"
                                >
                                    {formatDate(row.letter_date)}
                                </bdi>
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </ChartCard>
    );
}
