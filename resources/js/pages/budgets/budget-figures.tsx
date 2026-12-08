import { Link } from '@inertiajs/react';
import { LtrText } from '@/components/ltr-text';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show } from '@/routes/budgets/governorates';
import type { BudgetRow } from './types';

type AmountKey = 'allocated' | 'studies' | 'external' | 'spent' | 'remaining';

const COLUMNS: { key: AmountKey; title: string }[] = [
    { key: 'allocated', title: 'المخصص' },
    { key: 'studies', title: 'المصروف (دراسات الحالة)' },
    { key: 'external', title: 'المصروف (الحالات الإنسانية)' },
    { key: 'spent', title: 'إجمالي المصروف' },
    { key: 'remaining', title: 'المتبقي' },
];

/** An amount with its own currency; two currencies are never added into one figure. */
export function Money({ amount, label }: { amount: string; label: string }) {
    return (
        <span className="inline-flex items-baseline gap-1 whitespace-nowrap">
            <LtrText>{formatNumber(Number(amount), 2)}</LtrText>
            <span className="text-xs text-muted-foreground">{label}</span>
        </span>
    );
}

const rowKey = (row: BudgetRow) =>
    `${row.governorate_id ?? 'total'}-${row.currency}`;

/** Red while the governorate has spent more than it was allocated, or spent with nothing allocated. */
function cellClass(row: BudgetRow, key: AmountKey): string {
    return key === 'remaining' && Number(row.remaining) < 0
        ? 'font-bold text-destructive'
        : '';
}

function NameCell({ row, linked }: { row: BudgetRow; linked: boolean }) {
    if (!linked || row.governorate_id === null) {
        return <>{row.name}</>;
    }

    return (
        <Link
            href={show.url({ governorate: row.governorate_id })}
            className="underline underline-offset-4"
        >
            {row.name}
        </Link>
    );
}

type Props = {
    rows: BudgetRow[];
    totals: BudgetRow[];
    linked?: boolean;
};

/** A table on wide screens and cards on small ones, so nothing scrolls sideways. */
export function BudgetFigures({ rows, totals, linked = true }: Props) {
    const all = [...rows, ...totals];

    return (
        <section aria-label="الموازنات" className="space-y-2">
            <div className="hidden rounded-lg border md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>المحافظة</TableHead>
                            <TableHead>العملة</TableHead>
                            {COLUMNS.map((column) => (
                                <TableHead key={column.key}>
                                    {column.title}
                                </TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {all.map((row) => (
                            <TableRow
                                key={rowKey(row)}
                                className={cn(
                                    row.governorate_id === null &&
                                        'bg-muted font-bold',
                                )}
                            >
                                <TableCell>
                                    <NameCell row={row} linked={linked} />
                                </TableCell>
                                <TableCell>{row.currency_label}</TableCell>
                                {COLUMNS.map((column) => (
                                    <TableCell
                                        key={column.key}
                                        className={cellClass(row, column.key)}
                                    >
                                        <Money
                                            amount={row[column.key]}
                                            label={row.currency_label}
                                        />
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <ul className="space-y-2 md:hidden">
                {all.map((row) => (
                    <li
                        key={rowKey(row)}
                        className={cn(
                            'rounded-lg border p-3',
                            row.governorate_id === null && 'bg-muted',
                        )}
                    >
                        <div className="mb-2 font-bold">
                            <NameCell row={row} linked={linked} /> (
                            {row.currency_label})
                        </div>
                        <dl className="grid gap-1 text-sm">
                            {COLUMNS.map((column) => (
                                <div
                                    key={column.key}
                                    className="flex justify-between gap-2"
                                >
                                    <dt className="text-muted-foreground">
                                        {column.title}
                                    </dt>
                                    <dd className={cellClass(row, column.key)}>
                                        <Money
                                            amount={row[column.key]}
                                            label={row.currency_label}
                                        />
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </li>
                ))}
            </ul>
        </section>
    );
}
