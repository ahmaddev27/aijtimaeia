import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownUp, Download, X } from 'lucide-react';
import { useState } from 'react';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import {
    DateRangeFilter,
    FilterBar,
    FilterSelect,
    FilterText,
} from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import {
    ClickableRow,
    ListTable,
    LtrText,
    Td,
    Th,
} from '@/components/list-table';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { clearedQuery, countActiveFilters } from '@/lib/filters';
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

const statusVariant = (value: string) =>
    value === 'disbursed'
        ? 'default'
        : value === 'rejected'
          ? 'destructive'
          : 'secondary';

function Amount({ row }: { row: Row }) {
    return (
        <span className="font-medium">
            <LtrText>
                {row.amount} {row.currency}
            </LtrText>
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
                >
                    <LtrText>{row.number}</LtrText>
                </Link>
                <Badge variant={statusVariant(row.status.value)}>
                    {row.status.label}
                </Badge>
            </div>
            <div>{row.person_name ?? '—'}</div>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>{row.governorate ?? '—'}</span>
                <LtrText>{row.letter_date}</LtrText>
            </div>
            <Amount row={row} />
        </li>
    );
}

const toOptions = (items: IdOption[]): Option[] =>
    items.map((item) => ({ value: String(item.id), label: item.name }));

const toDraft = (filters: Props['filters']): Record<string, string> =>
    Object.fromEntries(
        Object.entries(filters).map(([key, value]) => [key, String(value)]),
    );

const cleanDraft = (draft: Record<string, string>): Record<string, string> =>
    Object.fromEntries(
        Object.entries(draft).filter(([, value]) => value !== ''),
    );

export default function CaseStudiesIndex({
    studies,
    filters,
    sort,
    dir,
    options,
    can,
}: Props) {
    const [draft, setDraft] = useState(() => toDraft(filters));
    const { busy, handlers } = useBusy();
    const exportUrl = exportRoute.url({ query: cleanDraft(draft) });
    const set = (key: string) => (value: string | null) =>
        setDraft((current) => ({ ...current, [key]: value ?? '' }));

    const go = (params: Record<string, string | number>) =>
        router.get(index.url(), params, {
            preserveState: true,
            ...handlers,
        });

    const clear = () => {
        setDraft({});
        go(clearedQuery({ sort, dir, per_page: studies.per_page }));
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
            <PageContainer>
                <PageHeader
                    title="دراسات الحالة"
                    description="الدراسات المسجلة مع حالتها. كل مبلغ يظهر بعملته ولا تُجمع العملتان."
                    actions={
                        can.export && (
                            <DownloadButton variant="outline" href={exportUrl}>
                                <Download aria-hidden />
                                تصدير Excel
                            </DownloadButton>
                        )
                    }
                />

                <FilterBar
                    activeCount={countActiveFilters(filters)}
                    onClear={clear}
                    onApply={() => go({ ...cleanDraft(draft), sort, dir })}
                    applying={busy}
                >
                    <FilterSelect
                        label="الحالة"
                        value={draft.status}
                        options={options.statuses}
                        onChange={set('status')}
                    />
                    <FilterSelect
                        label="العملة"
                        value={draft.currency}
                        options={options.currencies}
                        onChange={set('currency')}
                    />
                    <FilterSelect
                        label="المحافظة"
                        value={draft.governorate_id}
                        options={toOptions(options.governorates)}
                        onChange={set('governorate_id')}
                    />
                    <FilterSelect
                        label="المُنشئ"
                        value={draft.creator_id}
                        options={toOptions(options.creators)}
                        onChange={set('creator_id')}
                    />
                    <DateRangeFilter
                        from={draft.date_from}
                        to={draft.date_to}
                        onChange={({ from, to }) =>
                            setDraft((current) => ({
                                ...current,
                                date_from: from,
                                date_to: to,
                            }))
                        }
                    />
                    <FilterText
                        label="رقم الصادر"
                        numeric
                        value={draft.outgoing_number}
                        onChange={set('outgoing_number')}
                    />
                    <FilterText
                        label="سنة الصادر (اختياري)"
                        numeric
                        value={draft.outgoing_year}
                        onChange={set('outgoing_year')}
                    />
                </FilterBar>

                {busy ? (
                    <TableSkeleton columns={7} />
                ) : studies.data.length === 0 ? (
                    <EmptyState
                        title="لا توجد دراسات مطابقة"
                        action={
                            countActiveFilters(filters) > 0 && (
                                <Button
                                    variant="outline"
                                    className="min-h-11"
                                    onClick={clear}
                                >
                                    <X aria-hidden />
                                    مسح الفلاتر
                                </Button>
                            )
                        }
                    />
                ) : (
                    <>
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th>رقم الصادر</Th>
                                    <Th>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={toggleDate}
                                        >
                                            تاريخ الكتاب
                                            <ArrowDownUp aria-hidden />
                                        </Button>
                                    </Th>
                                    <Th className="w-1/4">الاسم</Th>
                                    <Th>المحافظة</Th>
                                    <Th>المبلغ</Th>
                                    <Th>الحالة</Th>
                                    <Th>المُنشئ</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {studies.data.map((row) => (
                                    <ClickableRow
                                        key={row.id}
                                        href={show.url(row.id)}
                                    >
                                        <Td>
                                            <Link
                                                href={show(row.id)}
                                                className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
                                            >
                                                <LtrText>{row.number}</LtrText>
                                            </Link>
                                        </Td>
                                        <Td>
                                            <LtrText>{row.letter_date}</LtrText>
                                        </Td>
                                        <Td>{row.person_name ?? '—'}</Td>
                                        <Td>{row.governorate ?? '—'}</Td>
                                        <Td>
                                            <Amount row={row} />
                                        </Td>
                                        <Td>
                                            <Badge
                                                variant={statusVariant(
                                                    row.status.value,
                                                )}
                                            >
                                                {row.status.label}
                                            </Badge>
                                        </Td>
                                        <Td>{row.creator ?? '—'}</Td>
                                    </ClickableRow>
                                ))}
                            </tbody>
                        </ListTable>
                        <ul className="flex flex-col gap-3 md:hidden">
                            {studies.data.map((row) => (
                                <RowCard key={row.id} row={row} />
                            ))}
                        </ul>
                    </>
                )}

                <ListPager
                    noun="الدراسات"
                    total={studies.total}
                    page={studies.page}
                    lastPage={studies.last_page}
                    onPage={toPage}
                />
            </PageContainer>
        </AppLayout>
    );
}
