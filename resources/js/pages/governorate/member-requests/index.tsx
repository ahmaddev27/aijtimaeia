import { Head, Link, usePage } from '@inertiajs/react';
import { AppAlert } from '@/components/app-alert';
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
import { Button } from '@/components/ui/button';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import { useListVisit } from '@/hooks/use-list-visit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { formatDate } from '@/lib/format';
import { index, show } from '@/routes/governorate/member-requests';
import type { BreadcrumbItem } from '@/types';
import type { PageErrors } from '@/types/ui';
import { RequestStatusBadge } from './request-status-badge';
import { SentBadge } from './sent-badge';
import type { MemberRequestRow, Paged, RequestFilters } from './types';

type Props = {
    requests: Paged<MemberRequestRow>;
    filters: RequestFilters;
    statuses: { value: string; label: string }[];
    sources: { value: string; label: string }[];
};

type Query = Record<string, string | number | null | undefined>;

const TITLE = 'طلبات المساعدة';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: index() }];

/** The query without the empty values, so the URL carries only what is in use. */
const compact = (query: Query): Record<string, string | number> =>
    Object.fromEntries(
        Object.entries(query).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== undefined && entry[1] !== '',
        ),
    );

function RequestCard({ row }: { row: MemberRequestRow }) {
    return (
        <li className="flex flex-col gap-2 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center font-bold text-primary underline-offset-4 hover:underline"
                >
                    {row.full_name}
                </Link>
                <span className="flex flex-wrap items-center gap-1">
                    <RequestStatusBadge
                        status={row.status}
                        label={row.status_label}
                    />
                    {row.sent && <SentBadge />}
                </span>
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>
                    {row.phone ? <LtrText>{row.phone}</LtrText> : '—'}
                </span>
                <LtrText>{formatDate(row.created_at)}</LtrText>
            </div>
            <span className="text-sm">
                عدد أفراد الأسرة: <LtrText>{String(row.family_size)}</LtrText>
            </span>
        </li>
    );
}

function RequestRow({ row }: { row: MemberRequestRow }) {
    return (
        <ClickableRow href={show.url(row.id)}>
            <Td>
                <Link
                    href={show(row.id)}
                    className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
                >
                    {row.full_name}
                </Link>
            </Td>
            <Td>{row.phone ? <LtrText>{row.phone}</LtrText> : '—'}</Td>
            <Td>
                <LtrText>{String(row.family_size)}</LtrText>
            </Td>
            <Td>
                <span className="flex flex-wrap items-center gap-1">
                    <RequestStatusBadge
                        status={row.status}
                        label={row.status_label}
                    />
                    {row.sent && <SentBadge />}
                </span>
            </Td>
            <Td>
                <LtrText>{formatDate(row.created_at)}</LtrText>
            </Td>
        </ClickableRow>
    );
}

export default function MemberRequestsIndex({
    requests,
    filters,
    statuses,
    sources,
}: Props) {
    const { busy, typed, go } = useListVisit(index.url());
    const [search, setSearch] = useSyncedState(filters.q ?? '');
    const { errors = {} } = usePage<{ errors?: PageErrors }>().props;
    const periodError = errors.date_to ?? errors.date_from;
    const active = countActiveFilters(filters);

    const query = (patch: Query = {}) =>
        compact({
            ...filters,
            q: search,
            per_page: requests.per_page,
            ...patch,
        });

    const clear = () => {
        setSearch('');
        go(compact({ per_page: requests.per_page }));
    };

    useLastPageRedirect(
        requests.page,
        requests.last_page,
        requests.total,
        (page) => go(query({ page })),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description="طلبات المساعدة الواردة من رابط محافظتك مع حالة كل طلب."
                />

                {periodError && <AppAlert tone="error">{periodError}</AppAlert>}

                <FilterBar compact activeCount={active} onClear={clear}>
                    <FilterText
                        label="بحث بالاسم"
                        value={search}
                        onChange={(value) => {
                            setSearch(value);
                            typed(query({ q: value, page: null }));
                        }}
                    />
                    <FilterSelect
                        label="الحالة"
                        value={filters.status}
                        options={statuses}
                        onChange={(value) =>
                            go(query({ status: value, page: null }))
                        }
                    />
                    <FilterSelect
                        label="المصدر"
                        value={filters.source}
                        options={sources}
                        onChange={(value) =>
                            go(query({ source: value, page: null }))
                        }
                    />
                    <DateRangeFilter
                        from={filters.date_from ?? ''}
                        to={filters.date_to ?? ''}
                        onChange={({ from, to }) =>
                            go(
                                query({
                                    date_from: from,
                                    date_to: to,
                                    page: null,
                                }),
                            )
                        }
                    />
                </FilterBar>

                {busy ? (
                    <TableSkeleton
                        rows={Math.min(requests.per_page, 20)}
                        columns={5}
                    />
                ) : requests.data.length === 0 ? (
                    <EmptyState
                        kind={active > 0 ? 'filtered' : 'none'}
                        title={
                            active > 0
                                ? 'لا توجد طلبات مطابقة'
                                : 'لا توجد طلبات بعد'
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
                                    <Th>الاسم</Th>
                                    <Th>الهاتف</Th>
                                    <Th>عدد أفراد الأسرة</Th>
                                    <Th>الحالة</Th>
                                    <Th>تاريخ الطلب</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.data.map((row) => (
                                    <RequestRow key={row.id} row={row} />
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={requests.data}
                            renderItem={(row) => (
                                <RequestCard key={row.id} row={row} />
                            )}
                            className="flex flex-col gap-3"
                        />
                    </>
                )}

                <ListPager
                    noun="الطلبات"
                    total={requests.total}
                    page={requests.page}
                    lastPage={requests.last_page}
                    onPage={(page) => go(query({ page }))}
                />
            </PageContainer>
        </AppLayout>
    );
}
