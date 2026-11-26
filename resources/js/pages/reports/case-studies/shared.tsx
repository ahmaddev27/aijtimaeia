import { Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DateField } from '@/components/date-field';
import { DownloadButton } from '@/components/download-button';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useBusy } from '@/hooks/use-busy';
import { actionIcons } from '@/lib/action-icons';
import { formatNumber } from '@/lib/format';
import { download } from '@/routes/exports';

export type Option = { value: string | number; label: string };

export type CurrencyRow = {
    currency: 'USD' | 'ILS';
    label: string;
    count: number;
    total: string;
};

export type Totals = { count: number; currencies: CurrencyRow[] };

export type Breakdown = {
    name: string;
    count: number;
    currencies: CurrencyRow[];
    governorate_id?: number | null;
    status?: string;
};

/** The list the number opens, or null when the row has no matching list filter. */
export type RowHref = (row: Breakdown, currency?: string) => string | null;

export type Filters = Record<string, string | number | undefined>;

const selectClass =
    'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

/** An amount with its own currency; two currencies are never added into one figure. */
export function money(row: CurrencyRow): string {
    return `${formatNumber(Number(row.total), 2)} ${row.label}`;
}

const toQuery = (form: HTMLFormElement): Record<string, string> =>
    Object.fromEntries(
        [...new FormData(form).entries()].filter(
            (pair): pair is [string, string] =>
                typeof pair[1] === 'string' && pair[1] !== '',
        ),
    );

function SelectFilter(props: {
    name: string;
    label: string;
    value: string | number | undefined;
    options: Option[];
}) {
    return (
        <label className="space-y-1 text-sm">
            <span className="text-muted-foreground">{props.label}</span>
            <select
                name={props.name}
                defaultValue={props.value ?? ''}
                className={selectClass}
            >
                <option value="">الكل</option>
                {props.options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

export function FilterForm(props: {
    url: string;
    filters: Filters;
    governorates: Option[];
    currencies: Option[];
    statuses?: Option[];
}) {
    const { busy, handlers } = useBusy();

    const apply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(props.url, toQuery(event.currentTarget), {
            preserveState: true,
            ...handlers,
        });
    };

    return (
        <form
            onSubmit={apply}
            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <label className="space-y-1 text-sm">
                <span className="text-muted-foreground">من تاريخ</span>
                <DateField
                    name="from"
                    defaultValue={String(props.filters.from ?? '')}
                />
            </label>
            <label className="space-y-1 text-sm">
                <span className="text-muted-foreground">إلى تاريخ</span>
                <DateField
                    name="to"
                    defaultValue={String(props.filters.to ?? '')}
                />
            </label>
            <SelectFilter
                name="governorate_id"
                label="المحافظة"
                value={props.filters.governorate_id}
                options={props.governorates}
            />
            {props.statuses && (
                <SelectFilter
                    name="status"
                    label="الحالة"
                    value={props.filters.status}
                    options={props.statuses}
                />
            )}
            <SelectFilter
                name="currency"
                label="العملة"
                value={props.filters.currency}
                options={props.currencies}
            />
            <div className="flex items-end">
                <Button
                    type="submit"
                    className="h-11 w-full sm:h-9 sm:w-auto"
                    icon={actionIcons.apply}
                    loading={busy}
                >
                    تطبيق
                </Button>
            </div>
        </form>
    );
}

export function ExportButtons(props: {
    type: string;
    filters: Filters;
    canExport: boolean;
}) {
    if (!props.canExport) {
        return null;
    }

    const link = (format: 'xlsx' | 'pdf') =>
        download.url(
            { type: props.type },
            { query: { ...props.filters, format } },
        );

    return (
        <>
            <DownloadButton
                variant="secondary"
                icon={actionIcons.exportExcel}
                href={link('xlsx')}
            >
                تصدير Excel
            </DownloadButton>
            <DownloadButton
                variant="secondary"
                icon={actionIcons.downloadPdf}
                href={link('pdf')}
            >
                تصدير PDF
            </DownloadButton>
        </>
    );
}

/** One total per currency: the count and the amount of that currency only. */
export function TotalsCards({ totals }: { totals: Totals }) {
    return (
        <section
            aria-label="الإجماليات"
            className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
        >
            <Card className="gap-2 py-4">
                <CardHeader>
                    <CardTitle className="text-sm text-muted-foreground">
                        عدد الدراسات
                    </CardTitle>
                </CardHeader>
                <CardContent className="text-2xl font-bold">
                    {formatNumber(totals.count)}
                </CardContent>
            </Card>
            {totals.currencies.map((row) => (
                <Card key={row.currency} className="gap-2 py-4">
                    <CardHeader>
                        <CardTitle className="text-sm text-muted-foreground">
                            المجموع بالعملة: {row.label} (
                            {formatNumber(row.count)})
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-2xl font-bold">
                        {money(row)}
                    </CardContent>
                </Card>
            ))}
        </section>
    );
}

function CountLink(props: { href: string | null; children: string }) {
    return props.href ? (
        <Link href={props.href} className="underline underline-offset-4">
            {props.children}
        </Link>
    ) : (
        <>{props.children}</>
    );
}

function Amounts(props: { row: Breakdown; href?: RowHref }) {
    return (
        <ul className="space-y-1">
            {props.row.currencies.map((currency) => (
                <li key={currency.currency}>
                    <CountLink
                        href={props.href?.(props.row, currency.currency) ?? null}
                    >
                        {formatNumber(currency.count)}
                    </CountLink>{' '}
                    - {money(currency)}
                </li>
            ))}
        </ul>
    );
}

/** A table on wide screens and cards on small ones, so nothing scrolls sideways. */
export function BreakdownList(props: {
    title: string;
    firstColumn: string;
    rows: Breakdown[];
    totals: Totals;
    href?: RowHref;
}) {
    return (
        <section className="space-y-2" aria-label={props.title}>
            <h2 className="text-base font-semibold">{props.title}</h2>
            <div className="hidden rounded-xl border md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{props.firstColumn}</TableHead>
                            <TableHead>العدد</TableHead>
                            <TableHead>المبالغ حسب العملة</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {props.rows.map((row) => (
                            <TableRow key={row.name}>
                                <TableCell>{row.name}</TableCell>
                                <TableCell>
                                    <CountLink href={props.href?.(row) ?? null}>
                                        {formatNumber(row.count)}
                                    </CountLink>
                                </TableCell>
                                <TableCell>
                                    <Amounts row={row} href={props.href} />
                                </TableCell>
                            </TableRow>
                        ))}
                        {props.totals.currencies.map((row) => (
                            <TableRow key={row.currency} className="font-bold">
                                <TableCell>الإجمالي ({row.label})</TableCell>
                                <TableCell>{formatNumber(row.count)}</TableCell>
                                <TableCell>{money(row)}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <ul className="space-y-2 md:hidden">
                {props.rows.map((row) => (
                    <li key={row.name} className="rounded-xl border p-3">
                        <div className="font-medium">
                            {row.name} (
                            <CountLink href={props.href?.(row) ?? null}>
                                {formatNumber(row.count)}
                            </CountLink>
                            )
                        </div>
                        <Amounts row={row} href={props.href} />
                    </li>
                ))}
                {props.totals.currencies.map((row) => (
                    <li
                        key={row.currency}
                        className="rounded-xl border bg-muted p-3 font-bold"
                    >
                        الإجمالي ({row.label}): {formatNumber(row.count)} -{' '}
                        {money(row)}
                    </li>
                ))}
            </ul>
        </section>
    );
}
