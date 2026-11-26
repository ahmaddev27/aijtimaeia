import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import type { SearchRow } from '@/lib/disbursement-search';

const HEADINGS = [
    'الاسم',
    'رقم الهوية',
    'رقم الصادر',
    'تاريخ الكتاب',
    'المبلغ',
    'الحالة',
];

function amountText(row: SearchRow): string {
    return `${row.amount} ${row.currency.label}`;
}

function NameLink({ row }: { row: SearchRow }) {
    return (
        <Link
            href={row.href}
            className="font-medium underline-offset-4 hover:underline"
        >
            {row.person_name}
        </Link>
    );
}

/** Cards under 768px. */
export function SearchResultCards({ rows }: { rows: SearchRow[] }) {
    return (
        <ul className="space-y-3 md:hidden">
            {rows.map((row) => (
                <li key={row.id} className="space-y-2 rounded-lg border p-4 text-sm">
                    <p className="text-base font-semibold break-words">
                        <NameLink row={row} />
                    </p>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                        <dt className="text-muted-foreground">رقم الهوية</dt>
                        <dd>{row.national_id}</dd>
                        <dt className="text-muted-foreground">رقم الصادر</dt>
                        <dd>{row.number}</dd>
                        <dt className="text-muted-foreground">تاريخ الكتاب</dt>
                        <dd>{row.letter_date}</dd>
                        <dt className="text-muted-foreground">المبلغ</dt>
                        <dd>{amountText(row)}</dd>
                        <dt className="text-muted-foreground">الحالة</dt>
                        <dd>
                            <Badge variant="outline">{row.status.label}</Badge>
                        </dd>
                    </dl>
                </li>
            ))}
        </ul>
    );
}

/** A plain table from 768px up. */
export function SearchResultTable({ rows }: { rows: SearchRow[] }) {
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
                            <td className="p-3">
                                <NameLink row={row} />
                            </td>
                            <td className="p-3">{row.national_id}</td>
                            <td className="p-3">{row.number}</td>
                            <td className="p-3">{row.letter_date}</td>
                            <td className="p-3">{amountText(row)}</td>
                            <td className="p-3">
                                <Badge variant="outline">{row.status.label}</Badge>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
