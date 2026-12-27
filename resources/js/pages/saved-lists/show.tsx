import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterSelect, FilterText } from '@/components/filter-bar';
import { ListPager } from '@/components/list-pager';
import { LtrText } from '@/components/ltr-text';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/hooks/use-confirm';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import { useListVisit } from '@/hooks/use-list-visit';
import type { ListQuery } from '@/hooks/use-list-visit';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { formatNumber } from '@/lib/format';
import type { ListItem, ListRow, Paginated } from '@/lib/saved-lists';
import { destroy, exportMethod, index, show } from '@/routes/saved-lists';
import { destroy as destroyRow, unlink } from '@/routes/saved-lists/rows';
import type { BreadcrumbItem } from '@/types';
import type { PageErrors } from '@/types/ui';
import { DateDialog, RenameDialog } from './list-dialogs';
import { RowList } from './row-list';
import { SettleDialog } from './settle-dialog';

type Filters = {
    q: string | null;
    status: string | null;
    aid: string | null;
    per_page: number;
};

type Props = {
    list: ListItem & { date_label: string; ignored_count: number };
    counts: {
        rows: number;
        linked: number;
        added: number;
        waiting: number;
        people: number;
    };
    filters: Filters;
    rows: Paginated<ListRow>;
    can: { manage: boolean; remove: boolean; export: boolean; aid: boolean };
};

type Open =
    | { kind: 'settle' | 'date'; row: ListRow }
    | { kind: 'rename' }
    | null;

const PER_PAGE_OPTIONS = [25, 50, 100, 200];

const STATUS_OPTIONS = [
    { value: 'linked', label: 'مربوط' },
    { value: 'waiting', label: 'بانتظار التأكيد' },
    { value: 'added', label: 'أضافه الكشف' },
];

const AID_OPTIONS = [
    { value: 'received', label: 'استلم' },
    { value: 'none', label: 'لم يستلم' },
];

function Counts({ counts }: { counts: Props['counts'] }) {
    const items = [
        ['الأسطر', counts.rows],
        ['المربوطة', counts.linked],
        ['أضافها الكشف', counts.added],
        ['بانتظار التأكيد', counts.waiting],
        ['أفراد مختلفون', counts.people],
    ] as const;

    return (
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            {items.map(([label, value]) => (
                <div
                    key={label}
                    className="rounded-lg border bg-card p-3 text-card-foreground"
                >
                    <dt className="text-sm text-muted-foreground">{label}</dt>
                    <dd className="text-xl font-bold tabular-nums">
                        {formatNumber(value)}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** The URL is the state of the rows: the filters and the page. */
function useRowFilters(listId: number, filters: Filters) {
    const { go, typed } = useListVisit(show.url(listId));
    const [q, setQ] = useState(filters.q ?? '');

    const query = (patch: Record<string, string | number | null>) =>
        Object.fromEntries(
            Object.entries({ ...filters, q, ...patch }).filter(
                ([, value]) => value !== null && value !== '',
            ),
        ) as ListQuery;

    return {
        q,
        search: (next: string) => {
            setQ(next);
            typed(query({ q: next }));
        },
        filter: (patch: Record<string, string | number | null>) =>
            go(query(patch)),
        clear: () => {
            setQ('');
            go({ per_page: filters.per_page });
        },
    };
}

/** A question first, then one request at a time. */
function useConfirmedDelete() {
    const confirm = useConfirm();
    const [busy, setBusy] = useState(false);

    const ask = async (
        url: string,
        title: string,
        description: string,
        confirmLabel: string,
    ) => {
        const sure = await confirm({
            title,
            description,
            confirmLabel,
            tone: 'destructive',
        });

        if (sure) {
            router.delete(url, {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            });
        }
    };

    return { busy, ask };
}

export default function SavedListShow({
    list,
    counts,
    filters,
    rows,
    can,
}: Props) {
    const [open, setOpen] = useState<Open>(null);
    const view = useRowFilters(list.id, filters);
    useLastPageRedirect(rows.page, rows.last_page, rows.total, (page) =>
        view.filter({ page }),
    );
    const removal = useConfirmedDelete();
    const { errors } = usePage<{ errors: PageErrors }>().props;
    const failure = errors.row ?? errors.person_id;
    const active = countActiveFilters({
        q: filters.q,
        status: filters.status,
        aid: filters.aid,
    });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'الكشوفات المحفوظة', href: index() },
        { title: list.name, href: show(list.id) },
    ];
    const close = () => setOpen(null);
    const target = (row: ListRow) => ({ list: list.id, row: row.id });

    const unlinkRow = (row: ListRow) =>
        void removal.ask(
            unlink.url(target(row)),
            'فك الربط؟',
            'يبقى السجل في الهيكل، ويعود السطر بانتظار التأكيد.',
            'فك الربط',
        );
    const removeRow = (row: ListRow) =>
        void removal.ask(
            destroyRow.url(target(row)),
            'حذف السطر من الكشف؟',
            'لا يحذف أي اسم من الهيكل.',
            'حذف',
        );
    const removeList = () =>
        void removal.ask(
            destroy.url(list.id),
            'حذف الكشف؟',
            'يحذف الكشف وأسطره فقط. لا يحذف أي اسم من الهيكل، حتى الذين أضافهم هذا الكشف. وتزول علامة «شهيد» المأخوذة منه.',
            'حذف',
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={list.name} />
            <PageContainer>
                <PageHeader
                    title={
                        <span className="[overflow-wrap:anywhere]">
                            {list.name}
                        </span>
                    }
                    description={
                        <>
                            أنشأه {list.created_by ?? '—'} بتاريخ{' '}
                            <LtrText>{list.created_at}</LtrText>. أسطر لم تُقرأ
                            عند الحفظ: {formatNumber(list.ignored_count)}.
                        </>
                    }
                    actions={
                        <>
                            <Badge variant="neutral">{list.kind.label}</Badge>
                            {can.export && (
                                <DownloadButton
                                    href={exportMethod.url(list.id)}
                                    className="min-h-11"
                                    variant="outline"
                                    icon={actionIcons.exportExcel}
                                >
                                    تنزيل Excel
                                </DownloadButton>
                            )}
                            {can.manage && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11"
                                    icon={actionIcons.edit}
                                    onClick={() => setOpen({ kind: 'rename' })}
                                >
                                    تعديل الاسم
                                </Button>
                            )}
                            {can.remove && (
                                <Button
                                    type="button"
                                    variant="soft-destructive"
                                    className="min-h-11"
                                    icon={actionIcons.delete}
                                    disabled={removal.busy}
                                    onClick={removeList}
                                >
                                    حذف الكشف
                                </Button>
                            )}
                        </>
                    }
                />

                <Counts counts={counts} />

                {failure && <AppAlert tone="error">{failure}</AppAlert>}

                <FilterBar
                    compact
                    activeCount={active}
                    onClear={view.clear}
                    search={
                        <FilterText
                            label="ابحث بالاسم أو رقم الهوية"
                            value={view.q}
                            onChange={view.search}
                        />
                    }
                >
                    <FilterSelect
                        label="الحالة"
                        value={filters.status ?? undefined}
                        options={STATUS_OPTIONS}
                        onChange={(status) =>
                            view.filter({ status, page: null })
                        }
                    />
                    {can.aid && (
                        <FilterSelect
                            label="المساعدة"
                            value={filters.aid ?? undefined}
                            options={AID_OPTIONS}
                            onChange={(aid) => view.filter({ aid, page: null })}
                        />
                    )}
                </FilterBar>

                {rows.data.length === 0 ? (
                    <EmptyState
                        kind={active > 0 ? 'filtered' : 'none'}
                        title={
                            active > 0
                                ? 'لا توجد أسطر مطابقة'
                                : 'لا توجد أسطر في هذا الكشف'
                        }
                    />
                ) : (
                    <RowList
                        rows={rows.data}
                        dateLabel={list.date_label}
                        canManage={can.manage}
                        disabled={removal.busy}
                        onSettle={(row) => setOpen({ kind: 'settle', row })}
                        onDate={(row) => setOpen({ kind: 'date', row })}
                        onUnlink={unlinkRow}
                        onRemove={removeRow}
                    />
                )}

                <ListPager
                    noun="الأسطر"
                    total={rows.total}
                    page={rows.page}
                    lastPage={rows.last_page}
                    onPage={(page) => view.filter({ page })}
                    perPage={filters.per_page}
                    perPageOptions={PER_PAGE_OPTIONS}
                    onPerPage={(perPage) =>
                        view.filter({ per_page: perPage, page: null })
                    }
                />

                {open?.kind === 'settle' && (
                    <SettleDialog
                        key={open.row.id}
                        listId={list.id}
                        row={open.row}
                        dateLabel={list.date_label}
                        onClose={close}
                    />
                )}
                {open?.kind === 'date' && (
                    <DateDialog
                        listId={list.id}
                        row={open.row}
                        dateLabel={list.date_label}
                        onClose={close}
                    />
                )}
                {open?.kind === 'rename' && (
                    <RenameDialog
                        listId={list.id}
                        name={list.name}
                        onClose={close}
                    />
                )}
            </PageContainer>
        </AppLayout>
    );
}
