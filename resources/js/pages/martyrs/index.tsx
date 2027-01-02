import { Head, Link } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterSelect, FilterText } from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import { useListVisit } from '@/hooks/use-list-visit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { Option } from '@/lib/case-study';
import { countActiveFilters } from '@/lib/filters';
import { download } from '@/routes/exports';
import { create, index } from '@/routes/martyrs';
import type { BreadcrumbItem } from '@/types';
import { PublicLink } from './public-link';
import { MartyrRows } from './rows';
import { StatusCounts } from './status-counts';
import type { Counts } from './status-counts';
import type { MartyrRow } from './types';

type Filters = Record<string, string | number | null>;

type Props = {
    martyrs: {
        data: MartyrRow[];
        page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    filters: Filters;
    options: { governorates: Option[]; link_statuses: Option[] };
    counts: Counts;
    bad_id_count: number;
    can: { manage: boolean; export: boolean };
    public_url: string | null;
    status?: string | null;
};

const PER_PAGE_OPTIONS = [25, 50, 100, 200] as const;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'بيانات الشهداء', href: index() },
];

/** The query without the empty values, so the URL carries only what is in use. */
const compact = (query: Filters): Record<string, string | number> =>
    Object.fromEntries(
        Object.entries(query).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== undefined && entry[1] !== '',
        ),
    );

function HeaderActions({
    can,
    filters,
}: {
    can: Props['can'];
    filters: Filters;
}) {
    return (
        <>
            {can.manage && (
                <Button asChild className="min-h-11">
                    <Link href={create()}>
                        <ActionIcon name="add" />
                        إضافة شهيد
                    </Link>
                </Button>
            )}
            {can.export && (
                <DownloadButton
                    variant="outline"
                    icon={actionIcons.exportExcel}
                    href={download.url(
                        { type: 'martyrs' },
                        { query: compact(filters) },
                    )}
                >
                    تصدير Excel
                </DownloadButton>
            )}
        </>
    );
}

export default function MartyrsIndex({
    martyrs,
    filters,
    options,
    counts,
    bad_id_count: badIdCount,
    can,
    public_url: publicUrl,
    status,
}: Props) {
    const { busy, typed, go } = useListVisit(index.url());
    const [search, setSearch] = useSyncedState(String(filters.q ?? ''));
    const active = countActiveFilters(filters);
    const onlyBadIds = Boolean(filters.bad_id);
    const query = (patch: Filters = {}) =>
        compact({
            ...filters,
            q: search,
            per_page: martyrs.per_page,
            ...patch,
        });
    const set = (key: string) => (value: string | null) =>
        go(query({ [key]: value, page: null }));
    const toPage = (page: number) => go(query({ page }));
    const clear = () => {
        setSearch('');
        go(compact({ per_page: martyrs.per_page }));
    };

    useLastPageRedirect(martyrs.page, martyrs.last_page, martyrs.total, toPage);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="بيانات الشهداء" />
            <PageContainer>
                {status && <AppAlert tone="success">{status}</AppAlert>}
                <PageHeader
                    title="بيانات الشهداء"
                    actions={
                        (can.manage || can.export) && (
                            <HeaderActions can={can} filters={filters} />
                        )
                    }
                />
                {publicUrl && <PublicLink url={publicUrl} />}
                <StatusCounts
                    statuses={options.link_statuses}
                    counts={counts}
                    selected={String(filters.link_status ?? '')}
                    onPick={set('link_status')}
                />
                {(badIdCount > 0 || onlyBadIds) && (
                    <Button
                        type="button"
                        variant={onlyBadIds ? 'default' : 'outline'}
                        icon={AlertTriangle}
                        aria-pressed={onlyBadIds}
                        className="min-h-11 self-start"
                        onClick={() => set('bad_id')(onlyBadIds ? null : '1')}
                    >
                        هوية فيها مشكلة{' '}
                        <bdi dir="ltr" className="tabular-nums">
                            {badIdCount}
                        </bdi>
                    </Button>
                )}
                <FilterBar compact activeCount={active} onClear={clear}>
                    <FilterText
                        label="بحث بالاسم أو رقم الهوية أو الجوال"
                        value={search}
                        onChange={(value) => {
                            setSearch(value);
                            typed(query({ q: value, page: null }));
                        }}
                    />
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id ?? undefined}
                        options={options.governorates}
                        onChange={set('governorate_id')}
                    />
                </FilterBar>

                {busy ? (
                    <TableSkeleton
                        rows={Math.min(martyrs.per_page, 20)}
                        columns={7}
                    />
                ) : martyrs.data.length === 0 ? (
                    <EmptyState
                        kind={active > 0 ? 'filtered' : 'none'}
                        title={
                            active > 0
                                ? 'لا توجد سجلات مطابقة'
                                : 'لا توجد سجلات بعد'
                        }
                    />
                ) : (
                    <MartyrRows rows={martyrs.data} />
                )}

                <ListPager
                    noun="السجلات"
                    total={martyrs.total}
                    page={martyrs.page}
                    lastPage={martyrs.last_page}
                    onPage={toPage}
                    perPage={martyrs.per_page}
                    perPageOptions={PER_PAGE_OPTIONS}
                    onPerPage={(perPage) =>
                        go(query({ per_page: perPage, page: null }))
                    }
                />
            </PageContainer>
        </AppLayout>
    );
}
