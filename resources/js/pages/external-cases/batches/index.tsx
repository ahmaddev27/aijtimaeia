import { Head, Link } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterSelect, FilterText } from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import { ClickableRow, ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import { useListVisit } from '@/hooks/use-list-visit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { toOptions } from '@/lib/select-value';
import { create, index, show } from '@/routes/external-case-batches';
import type { BreadcrumbItem } from '@/types';
import type { NamedItem } from '../types';
import { Totals } from './totals';
import type { BatchHeader, Paging } from './types';

type Props = {
    batches: Paging & { data: BatchHeader[] };
    filters: Record<string, string | number>;
    options: { governorates: NamedItem[] };
    can: { create: boolean; all_governorates: boolean };
};

type Query = Record<string, string | number | null | undefined>;

const TITLE = 'كشوف الحالات الإنسانية';

/** The page sizes the server takes (PER_PAGE_OPTIONS of the list service). */
const PER_PAGE_OPTIONS = [25, 50, 100, 200] as const;

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: index() }];

/** The query without the empty values, so the URL carries only what is in use. */
const compact = (query: Query): Record<string, string | number> =>
    Object.fromEntries(
        Object.entries(query).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== undefined && entry[1] !== '',
        ),
    );

function BatchCard({ row }: { row: BatchHeader }) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <Link
                href={show(row.id)}
                className="inline-flex min-h-11 min-w-11 items-center font-bold text-primary underline-offset-4 hover:underline"
            >
                <LtrText>{row.number}</LtrText>
            </Link>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>{row.governorate ?? '—'}</span>
                <LtrText>{row.created_at}</LtrText>
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm">
                <span>
                    عدد الحالات: <LtrText>{String(row.cases_count)}</LtrText>
                </span>
                <Totals totals={row.totals} />
            </div>
        </li>
    );
}

function BatchRow({ row }: { row: BatchHeader }) {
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
            <Td>{row.governorate ?? '—'}</Td>
            <Td>
                <LtrText>{String(row.cases_count)}</LtrText>
            </Td>
            <Td>
                <Totals totals={row.totals} />
            </Td>
            <Td>{row.created_by ?? '—'}</Td>
            <Td>
                <LtrText>{row.created_at}</LtrText>
            </Td>
        </ClickableRow>
    );
}

export default function ExternalCaseBatchesIndex({
    batches,
    filters,
    options,
    can,
}: Props) {
    const { busy, typed, go } = useListVisit(index.url());
    const [number, setNumber] = useSyncedState(
        String(filters.batch_number ?? ''),
    );
    const active = countActiveFilters(filters);

    const query = (patch: Query = {}) =>
        compact({
            ...filters,
            batch_number: number,
            per_page: batches.per_page,
            ...patch,
        });

    const set = (key: string) => (value: string | null) =>
        go(query({ [key]: value, page: null }));

    const clear = () => {
        setNumber('');
        go(compact({ per_page: batches.per_page }));
    };

    useLastPageRedirect(
        batches.page,
        batches.last_page,
        batches.total,
        (page) => go(query({ page })),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="كشوف الحالات الإنسانية. كل مجموع يظهر بعملته ولا تُجمع العملتان."
                    actions={
                        can.create && (
                            <Button asChild className="min-h-11">
                                <Link href={create()}>
                                    <ActionIcon name="add" />
                                    إنشاء كشف
                                </Link>
                            </Button>
                        )
                    }
                />

                <FilterBar compact activeCount={active} onClear={clear}>
                    <FilterText
                        label="رقم الكشف (مثال 15 أو 15/2026)"
                        value={number}
                        onChange={(value) => {
                            setNumber(value);
                            typed(query({ batch_number: value, page: null }));
                        }}
                    />
                    {can.all_governorates && (
                        <FilterSelect
                            label="المحافظة"
                            value={filters.governorate_id}
                            options={toOptions(options.governorates)}
                            onChange={set('governorate_id')}
                        />
                    )}
                </FilterBar>

                {busy ? (
                    <TableSkeleton
                        rows={Math.min(batches.per_page, 20)}
                        columns={6}
                    />
                ) : batches.data.length === 0 ? (
                    <EmptyState
                        kind={active > 0 ? 'filtered' : 'none'}
                        title={
                            active > 0
                                ? 'لا توجد كشوف مطابقة'
                                : 'لا توجد كشوف بعد'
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
                                    <Th className="w-28">رقم الكشف</Th>
                                    <Th>المحافظة</Th>
                                    <Th>عدد الحالات</Th>
                                    <Th>المجموع</Th>
                                    <Th>أنشأه</Th>
                                    <Th>تاريخ الإنشاء</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {batches.data.map((row) => (
                                    <BatchRow key={row.id} row={row} />
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={batches.data}
                            renderItem={(row) => (
                                <BatchCard key={row.id} row={row} />
                            )}
                            className="flex flex-col gap-3"
                        />
                    </>
                )}

                <ListPager
                    noun="الكشوف"
                    total={batches.total}
                    page={batches.page}
                    lastPage={batches.last_page}
                    onPage={(page) => go(query({ page }))}
                    perPage={batches.per_page}
                    perPageOptions={PER_PAGE_OPTIONS}
                    onPerPage={(perPage) =>
                        go(query({ per_page: perPage, page: null }))
                    }
                />
            </PageContainer>
        </AppLayout>
    );
}
