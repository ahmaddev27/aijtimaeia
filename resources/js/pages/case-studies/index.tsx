import { Head, Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { DateField } from '@/components/date-field';
import { DownloadButton } from '@/components/download-button';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { exportMethod as exportRoute, index, show } from '@/routes/case-studies';
import type { BreadcrumbItem } from '@/types';

type Row = {
    id: number;
    number: string;
    person_id: number;
    person_name: string | null;
    letter_date: string | null;
    governorate: string | null;
    amount: string;
    currency: string;
    currency_label: string;
    status: { value: string; label: string };
    creator: string | null;
    created_at: string | null;
};

type Paged = {
    data: Row[];
    page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

type Option = { value: string; label: string };
type IdOption = { id: number; name: string };

type Props = {
    studies: Paged;
    filters: Record<string, string | number>;
    sort: string;
    dir: 'asc' | 'desc';
    options: {
        statuses: Option[];
        currencies: Option[];
        governorates: IdOption[];
        creators: IdOption[];
    };
    can: { export: boolean };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'دراسات الحالة', href: index() },
];

const selectClass =
    'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

function SelectFilter(props: {
    name: string;
    label: string;
    value: string | number | undefined;
    options: { value: string | number; label: string }[];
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

function TextFilter(props: {
    name: string;
    label: string;
    value: string | number | undefined;
    date?: boolean;
    numeric?: boolean;
}) {
    return (
        <label className="space-y-1 text-sm">
            <span className="text-muted-foreground">{props.label}</span>
            {props.date ? (
                <DateField
                    name={props.name}
                    defaultValue={String(props.value ?? '')}
                    className="h-11"
                />
            ) : (
                <Input
                    name={props.name}
                    type="text"
                    inputMode={props.numeric ? 'numeric' : undefined}
                    defaultValue={props.value ?? ''}
                    className="h-11"
                />
            )}
        </label>
    );
}

const toQuery = (form: HTMLFormElement): Record<string, string> =>
    Object.fromEntries(
        [...new FormData(form).entries()].filter(
            (pair): pair is [string, string] =>
                typeof pair[1] === 'string' && pair[1] !== '',
        ),
    );

function Amount({ row }: { row: Row }) {
    return (
        <span dir="ltr" className="font-medium">
            {row.amount} {row.currency}
        </span>
    );
}

function RowCard({ row }: { row: Row }) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
                    dir="ltr"
                >
                    {row.number}
                </Link>
                <StatusBadge
                    status={row.status.value}
                    label={row.status.label}
                />
            </div>
            <div>{row.person_name ?? '—'}</div>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>{row.governorate ?? '—'}</span>
                <span dir="ltr" className="tabular-nums">
                    {row.letter_date}
                </span>
            </div>
            <Amount row={row} />
        </li>
    );
}

export default function CaseStudiesIndex({
    studies,
    filters,
    sort,
    dir,
    options,
    can,
}: Props) {
    const [query, setQuery] = useState<Record<string, string>>({});
    const { busy, handlers } = useBusy();
    const exportUrl = exportRoute.url({ query });

    const go = (params: Record<string, string | number>) =>
        router.get(index.url(), params, {
            preserveState: true,
            ...handlers,
        });

    const apply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        go({ ...toQuery(event.currentTarget), sort, dir });
    };

    const toggleDate = () =>
        go({
            ...filters,
            sort: 'letter_date',
            dir: dir === 'desc' ? 'asc' : 'desc',
        });

    const toPage = (page: number) =>
        go({ ...filters, sort, dir, page, per_page: studies.per_page });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="دراسات الحالة" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="دراسات الحالة"
                    description="الدراسات المسجلة مع حالتها. كل مبلغ يظهر بعملته ولا تُجمع العملتان."
                    actions={
                        can.export && (
                            <DownloadButton
                                variant="secondary"
                                icon={actionIcons.exportExcel}
                                href={exportUrl}
                            >
                                تصدير Excel
                            </DownloadButton>
                        )
                    }
                />

                <form
                    onSubmit={apply}
                    onChange={(e) => setQuery(toQuery(e.currentTarget))}
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <SelectFilter
                        name="status"
                        label="الحالة"
                        value={filters.status}
                        options={options.statuses}
                    />
                    <SelectFilter
                        name="currency"
                        label="العملة"
                        value={filters.currency}
                        options={options.currencies}
                    />
                    <SelectFilter
                        name="governorate_id"
                        label="المحافظة"
                        value={filters.governorate_id}
                        options={options.governorates.map((item) => ({
                            value: item.id,
                            label: item.name,
                        }))}
                    />
                    <SelectFilter
                        name="creator_id"
                        label="المُنشئ"
                        value={filters.creator_id}
                        options={options.creators.map((item) => ({
                            value: item.id,
                            label: item.name,
                        }))}
                    />
                    <TextFilter
                        name="date_from"
                        label="من تاريخ"
                        date
                        value={filters.date_from}
                    />
                    <TextFilter
                        name="date_to"
                        label="إلى تاريخ"
                        date
                        value={filters.date_to}
                    />
                    <TextFilter
                        name="outgoing_number"
                        label="رقم الصادر"
                        numeric
                        value={filters.outgoing_number}
                    />
                    <TextFilter
                        name="outgoing_year"
                        label="سنة الصادر (اختياري)"
                        numeric
                        value={filters.outgoing_year}
                    />
                    <div className="flex items-end gap-2">
                        <Button
                            type="submit"
                            className="h-11"
                            icon={actionIcons.apply}
                            loading={busy}
                        >
                            تطبيق
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11"
                            icon={actionIcons.clearFilters}
                            onClick={() => router.get(index.url())}
                        >
                            إعادة ضبط
                        </Button>
                    </div>
                </form>

                <div className="hidden overflow-x-auto rounded-xl border md:block">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>رقم الصادر</TableHead>
                                <TableHead>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        icon={actionIcons.sort}
                                        onClick={toggleDate}
                                    >
                                        تاريخ الكتاب
                                    </Button>
                                </TableHead>
                                <TableHead>الاسم</TableHead>
                                <TableHead>المحافظة</TableHead>
                                <TableHead>المبلغ</TableHead>
                                <TableHead>الحالة</TableHead>
                                <TableHead>المُنشئ</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {studies.data.map((row) => (
                                <TableRow key={row.id}>
                                    <TableCell dir="ltr" className="text-end">
                                        <Link
                                            href={show(row.id)}
                                            className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
                                        >
                                            {row.number}
                                        </Link>
                                    </TableCell>
                                    <TableCell
                                        dir="ltr"
                                        className="text-end tabular-nums"
                                    >
                                        {row.letter_date}
                                    </TableCell>
                                    <TableCell>
                                        {row.person_name ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        {row.governorate ?? '—'}
                                    </TableCell>
                                    <TableCell>
                                        <Amount row={row} />
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            status={row.status.value}
                                            label={row.status.label}
                                        />
                                    </TableCell>
                                    <TableCell>{row.creator ?? '—'}</TableCell>
                                </TableRow>
                            ))}
                            {studies.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={7}
                                        className="text-center text-muted-foreground"
                                    >
                                        لا توجد دراسات مطابقة.
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </div>

                <ul className="flex flex-col gap-3 md:hidden">
                    {studies.data.map((row) => (
                        <RowCard key={row.id} row={row} />
                    ))}
                    {studies.data.length === 0 && (
                        <li className="text-center text-muted-foreground">
                            لا توجد دراسات مطابقة.
                        </li>
                    )}
                </ul>

                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="text-muted-foreground">
                        {studies.total} دراسة
                        {studies.from !== null &&
                            ` (${studies.from}–${studies.to})`}
                    </span>
                    <Button
                        variant="outline"
                        icon={actionIcons.back}
                        disabled={studies.page <= 1}
                        onClick={() => toPage(studies.page - 1)}
                    >
                        السابق
                    </Button>
                    <Button
                        variant="outline"
                        icon={actionIcons.next}
                        disabled={studies.page >= studies.last_page}
                        onClick={() => toPage(studies.page + 1)}
                    >
                        التالي
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
