import { Link } from '@inertiajs/react';
import type { PendingRow } from '@/lib/pending';

function RowLink({ row, children }: { row: PendingRow; children: string }) {
    return row.href ? (
        <Link href={row.href} className="font-medium underline-offset-4 hover:underline">
            {children}
        </Link>
    ) : (
        <span className="font-medium">{children}</span>
    );
}

function amountText(row: PendingRow): string {
    return `${row.amount} ${row.currency.label}`;
}

/** Cards under 768px: the whole card opens the study through its name link. */
export function PendingCards({ rows }: { rows: PendingRow[] }) {
    return (
        <ul className="space-y-3 md:hidden">
            {rows.map((row) => (
                <li key={row.id} className="space-y-2 rounded-lg border p-4 text-sm">
                    <p className="text-base font-semibold break-words">
                        <RowLink row={row}>{row.person_name}</RowLink>
                    </p>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                        <dt className="text-muted-foreground">رقم/سنة</dt>
                        <dd>{row.number}</dd>
                        <dt className="text-muted-foreground">المبلغ</dt>
                        <dd>{amountText(row)}</dd>
                        <dt className="text-muted-foreground">المحافظة</dt>
                        <dd>{row.governorate ?? '—'}</dd>
                        <dt className="text-muted-foreground">المُنشئ</dt>
                        <dd>{row.creator ?? '—'}</dd>
                        <dt className="text-muted-foreground">التاريخ</dt>
                        <dd>{row.created_on}</dd>
                    </dl>
                </li>
            ))}
        </ul>
    );
}

const HEADINGS = ['رقم/سنة', 'الاسم', 'المبلغ', 'المحافظة', 'المُنشئ', 'التاريخ'];

/** A plain table from 768px up. */
export function PendingTable({ rows }: { rows: PendingRow[] }) {
    return (
        <div className="hidden overflow-x-auto rounded-lg border md:block">
            <table className="w-full text-sm">
                <thead className="bg-muted/50">
                    <tr>
                        {HEADINGS.map((heading) => (
                            <th key={heading} className="p-3 text-start font-medium">
                                {heading}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.id} className="border-t">
                            <td className="p-3">{row.number}</td>
                            <td className="p-3">
                                <RowLink row={row}>{row.person_name}</RowLink>
                            </td>
                            <td className="p-3">{amountText(row)}</td>
                            <td className="p-3">{row.governorate ?? '—'}</td>
                            <td className="p-3">{row.creator ?? '—'}</td>
                            <td className="p-3">{row.created_on}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
