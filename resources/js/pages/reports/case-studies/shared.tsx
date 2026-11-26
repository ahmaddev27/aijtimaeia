import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { DownloadButton } from '@/components/download-button';
import { ExportGroup } from '@/components/export-group';
import {
    DateRangeFilter,
    FilterBar,
    FilterSelect,
} from '@/components/filter-bar';
import type { FilterOption } from '@/components/filter-bar';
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
import { countActiveFilters } from '@/lib/filters';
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

/** An amount with its own currency; two currencies are never added into one figure. */
export function money(row: CurrencyRow): string {
    return `${formatNumber(Number(row.total), 2)} ${row.label}`;
}

const toOptions = (options: Option[]): FilterOption[] =>
    options.map((option) => ({
        value: String(option.value),
        label: option.label,
    }));

const toDraft = (filters: Filters): Record<string, string> =>
    Object.fromEntries(
        Object.entries(filters).map(([key, value]) => [key, String(value ?? '')]),
    );

export function FilterForm(props: {
    url: string;
    filters: Filters;
    governorates: Option[];
    currencies: Option[];
    statuses?: Option[];
}) {
    const { busy, handlers } = useBusy();
    const [draft, setDraft] = useState(() => toDraft(props.filters));
    const set = (key: string) => (value: string | null) =>
        setDraft((current) => ({ ...current, [key]: value ?? '' }));

    const go = (query: Record<string, string>) =>
        router.get(props.url, query, { preserveState: true, ...handlers });

    const apply = () =>
        go(
            Object.fromEntries(
                Object.entries(draft).filter(([, value]) => value !== ''),
            ),
        );

    const clear = () => {
        setDraft({});
        go({});
    };

    return (
        <FilterBar
            activeCount={countActiveFilters(props.filters)}
            onClear={clear}
            onApply={apply}
            applying={busy}
        >
            <DateRangeFilter
                from={draft.from}
                to={draft.to}
                onChange={({ from, to }) =>
                    setDraft((current) => ({ ...current, from, to }))
                }
            />
            <FilterSelect
                label="المحافظة"
                value={draft.governorate_id}
                options={toOptions(props.governorates)}
                onChange={set('governorate_id')}
            />
            {props.statuses && (
                <FilterSelect
                    label="الحالة"
                    value={draft.status}
                    options={toOptions(props.statuses)}
                    onChange={set('status')}
                />
            )}
            <FilterSelect
                label="العملة"
                value={draft.currency}
                options={toOptions(props.currencies)}
                onChange={set('currency')}
            />
        </FilterBar>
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
        <ExportGroup>
            <DownloadButton
                variant="outline"
                icon={actionIcons.exportExcel}
                href={link('xlsx')}
            >
                تصدير Excel
            </DownloadButton>
            <DownloadButton
                variant="outline"
                icon={actionIcons.downloadPdf}
                href={link('pdf')}
            >
                تصدير PDF
            </DownloadButton>
        </ExportGroup>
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
                <CardContent className="text-2xl font-bold tabular-nums">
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
                    <CardContent className="text-2xl font-bold tabular-nums">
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
        <ul className="space-y-1 tabular-nums">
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
                            <TableRow key={row.currency} className="font-bold tabular-nums">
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
