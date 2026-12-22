import { Link } from '@inertiajs/react';
import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as showFund } from '@/routes/budgets/funds';
import { show as showGovernorate } from '@/routes/budgets/governorates';
import {
    REPORT_COLUMNS,
    REPORT_TONES,
    cellClass,
    isZero,
    parseLineKey,
    rowAmounts,
} from './report-style';
import type { ReportColumn } from './report-style';
import type { BudgetReport, ReportRow } from './types';

function lineHref(key: string): string | null {
    const line = parseLineKey(key);

    if (!line) {
        return null;
    }

    return line.kind === 'governorate'
        ? showGovernorate.url({ governorate: line.id })
        : showFund.url({ fund: line.id });
}

function NameLink({ row, total }: { row: ReportRow; total: boolean }) {
    const href = total ? null : lineHref(row.key);

    if (!href) {
        return <>{row.name}</>;
    }

    return (
        <Link href={href} className="underline underline-offset-4">
            {row.name}
        </Link>
    );
}

function Amount({ value }: { value: string }) {
    return <LtrText>{formatNumber(Number(value), 2)}</LtrText>;
}

function cellContent(column: ReportColumn, row: ReportRow, total: boolean) {
    if (column === 'number') {
        return row.number ?? '';
    }

    if (column === 'name') {
        return <NameLink row={row} total={total} />;
    }

    return <Amount value={row[column]} />;
}

function amountOf(column: ReportColumn, row: ReportRow): string | undefined {
    return column === 'number' || column === 'name' ? undefined : row[column];
}

function BodyRow({ row, total }: { row: ReportRow; total: boolean }) {
    return (
        <tr>
            {REPORT_COLUMNS.map(({ key }) => (
                <td
                    key={key}
                    className={cn(
                        'border px-3 py-2 text-center',
                        cellClass(key, { total, amount: amountOf(key, row) }),
                    )}
                >
                    {cellContent(key, row, total)}
                </td>
            ))}
        </tr>
    );
}

function Card({ row, total }: { row: ReportRow; total: boolean }) {
    return (
        <li
            className={cn(
                'rounded-lg border p-3',
                total && 'bg-muted font-bold',
            )}
        >
            <div className="mb-2 font-bold">
                {row.number !== null && (
                    <span className="me-2">{row.number}</span>
                )}
                <NameLink row={row} total={total} />
            </div>
            <dl className="grid gap-1 text-sm">
                {rowAmounts(row).map(([key, value]) => (
                    <div key={key} className="flex justify-between gap-2">
                        <dt className="text-muted-foreground">
                            {REPORT_COLUMNS.find((c) => c.key === key)?.title}
                        </dt>
                        <dd
                            className={cn(
                                ['spent', 'remaining'].includes(key) &&
                                    isZero(value) &&
                                    REPORT_TONES.zero,
                            )}
                        >
                            <Amount value={value} />
                        </dd>
                    </div>
                ))}
            </dl>
        </li>
    );
}

/** The monthly report: the committee's coloured table on wide screens, cards on small ones. */
export function ReportTable({ report }: { report: BudgetReport }) {
    return (
        <section aria-label="تقرير الموازنة الشهري" className="space-y-2">
            <div className="relative hidden overflow-x-auto rounded-lg md:block">
                <table
                    aria-label="جدول الموازنة الشهرية"
                    className="w-full border-collapse text-sm"
                >
                    <thead>
                        <tr>
                            {REPORT_COLUMNS.map((column) => (
                                <th
                                    key={column.key}
                                    scope="col"
                                    className={cn(
                                        'border px-3 py-2 text-center',
                                        REPORT_TONES.header,
                                    )}
                                >
                                    {column.title}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {report.rows.map((row) => (
                            <BodyRow key={row.key} row={row} total={false} />
                        ))}
                        <BodyRow row={report.total} total />
                    </tbody>
                </table>
            </div>
            <ul className="space-y-2 md:hidden">
                {report.rows.map((row) => (
                    <Card key={row.key} row={row} total={false} />
                ))}
                <Card row={report.total} total />
            </ul>
        </section>
    );
}
