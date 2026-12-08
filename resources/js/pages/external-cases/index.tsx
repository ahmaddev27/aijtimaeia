import { Head, Link } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { Amount } from '@/components/amount';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import {
    DateRangeFilter,
    FilterBar,
    FilterSelect,
    FilterText,
} from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import { useListVisit } from '@/hooks/use-list-visit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { toOptions } from '@/lib/select-value';
import {
    create,
    exportMethod as exportRoute,
    index,
    show,
} from '@/routes/external-cases';
import type { BreadcrumbItem } from '@/types';
import type { NamedItem, Option, StatusValue } from './types';

type Row = {
    id: number;
    number: string;
    person_name: string | null;
    governorate: string | null;
    letter_date: string | null;
    amount: string | null;
    currency: string | null;
    currency_label: string | null;
    status: StatusValue;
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

type Props = {
    cases: Paged;
    filters: Record<string, string | number>;
    options: {
        statuses: Option[];
        date_bases: Option[];
        governorates: NamedItem[];
    };
    can: { create: boolean; export: boolean; all_governorates: boolean };
};

/** Paging never narrows a list; the date basis narrows nothing until a period is set. */
const IGNORED_WITHOUT_PERIOD = [
    'page',
    'per_page',
    'sort',
    'dir',
    'date_basis',
];

type Query = Record<string, string | number | null | undefined>;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'حالات إنسانية', href: index() },
];

/** The query without the empty values, so the URL carries only what is in use. */
const compact = (query: Query): Record<string, string | number> =>
    Object.fromEntries(
        Object.entries(query).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== undefined && entry[1] !== '',
        ),
    );

function RowCard({ row }: { row: Row }) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center font-bold text-primary underline-offset-4 hover:underline"
                >
                    <LtrText>{row.number}</LtrText>
                </Link>
                <StatusBadge
                    status={row.status.value}
                    label={row.status.label}
                />
            </div>
            <div>{row.person_name ?? '—'}</div>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>{row.governorate ?? '—'}</span>
                <LtrText>{row.letter_date}</LtrText>
            </div>
            <Amount amount={row.amount} currency={row.currency_label} />
        </li>
    );
}

function CaseRow({ row }: { row: Row }) {
    return (
        <ClickableRow href={show.url(row.id)}>
            <Td>
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
                >
                    <LtrText>{row.number}</LtrText>
                </Link>
            </Td>
            <Td>{row.person_name ?? '—'}</Td>
            <Td className="text-end">
                <Amount amount={row.amount} currency={row.currency_label} />
            </Td>
            <Td>
                <StatusBadge
                    status={row.status.value}
                    label={row.status.label}
                />
            </Td>
            <Td>{row.governorate ?? '—'}</Td>
            <Td>
                <LtrText>{row.letter_date}</LtrText>
            </Td>
        </ClickableRow>
    );
}

export default function ExternalCasesIndex({
    cases,
    filters,
    options,
    can,
}: Props) {
    const { busy, typed, go } = useListVisit(index.url());
    const [number, setNumber] = useSyncedState(
        String(filters.outgoing_number ?? ''),
    );
    const [search, setSearch] = useSyncedState(String(filters.q ?? ''));
    // The basis only says which date the period reads, so it counts once a period is set.
    const hasPeriod = Boolean(filters.date_from || filters.date_to);
    const active = countActiveFilters(
        filters,
        hasPeriod ? undefined : IGNORED_WITHOUT_PERIOD,
    );
    // The export follows the filters the table shows, not what is half-typed in the boxes.
    const exportUrl = exportRoute.url({ query: compact(filters) });

    /** Today's filters and page size, with the changes of one filter. */
    const query = (patch: Query = {}) =>
        compact({
            ...filters,
            outgoing_number: number,
            q: search,
            per_page: cases.per_page,
            ...patch,
        });

    const set = (key: string) => (value: string | null) =>
        go(query({ [key]: value, page: null }));

    const clear = () => {
        setNumber('');
        setSearch('');
        go(compact({ per_page: cases.per_page }));
    };

    const toPage = (page: number) => go(query({ page }));

    useLastPageRedirect(cases.page, cases.last_page, cases.total, (page) =>
        go(query({ page })),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="حالات إنسانية" />
            <PageContainer>
                <PageHeader
                    title="حالات إنسانية"
                    description="الحالات الإنسانية لأفراد من خارج الهيكل مع حالتها. كل مبلغ يظهر بعملته ولا تُجمع العملتان."
                    actions={
                        (can.create || can.export) && (
                            <>
                                {can.create && (
                                    <Button asChild className="min-h-11">
                                        <Link href={create()}>
                                            <ActionIcon name="add" />
                                            إضافة حالة
                                        </Link>
                                    </Button>
                                )}
                                {can.export && (
                                    <DownloadButton
                                        variant="outline"
                                        icon={actionIcons.exportExcel}
                                        href={exportUrl}
                                    >
                                        تصدير Excel
                                    </DownloadButton>
                                )}
                            </>
                        )
                    }
                />

                <FilterBar compact activeCount={active} onClear={clear}>
                    <FilterText
                        label="بحث بالاسم أو رقم الهوية"
                        value={search}
                        onChange={(value) => {
                            setSearch(value);
                            typed(query({ q: value, page: null }));
                        }}
                    />
                    <FilterSelect
                        label="الحالة"
                        value={filters.status}
                        options={options.statuses}
                        onChange={set('status')}
                    />
                    {can.all_governorates && (
                        <FilterSelect
                            label="المحافظة"
                            value={filters.governorate_id}
                            options={toOptions(options.governorates)}
                            onChange={set('governorate_id')}
                        />
                    )}
                    <FilterSelect
                        label="الفترة حسب"
                        value={filters.date_basis}
                        options={options.date_bases}
                        allLabel="تاريخ الكتاب"
                        disabled={!hasPeriod}
                        disabledHint="اختر فترة أولاً"
                        onChange={set('date_basis')}
                    />
                    <DateRangeFilter
                        from={String(filters.date_from ?? '')}
                        to={String(filters.date_to ?? '')}
                        onChange={({ from, to }) =>
                            go(
                                query({
                                    date_from: from,
                                    date_to: to,
                                    ...(from || to ? {} : { date_basis: null }),
                                    page: null,
                                }),
                            )
                        }
                    />
                    <FilterText
                        label="رقم الصادر (مثال 15 أو 15/2026)"
                        value={number}
                        onChange={(value) => {
                            setNumber(value);
                            typed(query({ outgoing_number: value, page: null }));
                        }}
                    />
                </FilterBar>

                {busy ? (
                    <TableSkeleton
                        rows={Math.min(cases.per_page, 20)}
                        columns={6}
                    />
                ) : cases.data.length === 0 ? (
                    <EmptyState
                        kind={active > 0 ? 'filtered' : 'none'}
                        title={
                            active > 0
                                ? 'لا توجد حالات مطابقة'
                                : 'لا توجد حالات بعد'
                        }
                        action={
                            active > 0 && (
                                <Button
                                    variant="outline"
                                    className="min-h-11"
                                    icon={actionIcons.clearFilters}
                                    onClick={clear}
                                >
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
                                    <Th className="w-28">رقم الصادر</Th>
                                    <Th className="min-w-56">الاسم</Th>
                                    <Th className="w-32 text-end">المبلغ</Th>
                                    <Th className="w-28">الحالة</Th>
                                    <Th>المحافظة</Th>
                                    <Th>تاريخ الكتاب</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {cases.data.map((row) => (
                                    <CaseRow key={row.id} row={row} />
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={cases.data}
                            renderItem={(row) => (
                                <RowCard key={row.id} row={row} />
                            )}
                            className="flex flex-col gap-3"
                        />
                    </>
                )}

                <ListPager
                    noun="الحالات"
                    total={cases.total}
                    page={cases.page}
                    lastPage={cases.last_page}
                    onPage={toPage}
                />
            </PageContainer>
        </AppLayout>
    );
}
