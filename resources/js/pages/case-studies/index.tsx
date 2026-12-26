import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { Amount } from '@/components/amount';
import { AppAlert } from '@/components/app-alert';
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
import { RowActions, hasRowActions } from '@/components/row-actions';
import type { RowActionRules } from '@/components/row-actions';
import { TableSkeleton } from '@/components/skeletons';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useConfirm } from '@/hooks/use-confirm';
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
} from '@/routes/case-studies';
import { create as importCreate } from '@/routes/case-studies/import';
import { store as storeCorrespondence } from '@/routes/correspondences';
import type { BreadcrumbItem } from '@/types';
import { LetterDownload } from '../correspondences/letter-download';
import { BulkDeleteDialog } from './bulk-delete-dialog';
import { CorrespondenceConfirmDialog } from './correspondence-confirm-dialog';
import { DeleteStudyDialog } from './delete-study-dialog';
import { MonthlySheetDialog } from './monthly-sheet-dialog';
import { studyRowKit } from './row-kit';
import { CaseStudySearchBox } from './search-box';
import {
    filterScopeKey,
    pageFullyChosen,
    sendBlockedReason,
    togglePageSelection,
} from './selection';
import type { SelectionRights } from './selection';
import { RowCheckbox, RowNote, SelectionBar } from './selection-parts';

type Row = {
    id: number;
    number: string;
    person_id: number;
    person_name: string | null;
    letter_date: string | null;
    governorate_id: number | null;
    governorate: string | null;
    amount: string | null;
    currency: string | null;
    currency_label: string | null;
    status: { value: string; label: string };
    correspondence?: { id: number; number: string } | null;
    send_mode?: 'create' | 'disburse' | null;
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
        date_bases: Option[];
        sheet_bases: Record<string, string>;
        governorates: IdOption[];
        creators: IdOption[];
        committees: IdOption[];
    };
    can: {
        create: boolean;
        export: boolean;
        import: boolean;
        correspond: boolean;
        view_letters: boolean;
        update: boolean;
        delete: boolean;
        delete_disbursed: boolean;
        print: boolean;
        disburse: boolean;
        monthly_sheet: boolean;
    };
    recipient_set: boolean;
    searchError: string | null;
    send_notes: RowActionRules['notes'];
    status?: string | null;
    print?: number | null;
};

/** The page sizes the server takes (CaseStudyListService::PER_PAGE_OPTIONS). */
const PER_PAGE_OPTIONS = [25, 50, 100, 200] as const;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'دراسات الحالة', href: index() },
];

/** The creator is also on the study page: a small laptop leaves it out so the action icons fit without scrolling. */
const CREATOR_CELL = 'max-[85rem]:hidden';

type Selection = {
    chosen: Row[];
    rights: SelectionRights;
    onToggle: (row: Row, checked: boolean) => void;
};

type Actions = {
    rules: RowActionRules;
    onAsk: (id: number) => void;
    onDelete: (id: number) => void;
};

function RowCard({
    row,
    selection,
    actions,
}: {
    row: Row;
    selection: Selection | null;
    actions: Actions | null;
}) {
    return (
        <li
            key={row.id}
            className="flex flex-col gap-2 rounded-xl border p-4"
        >
            <div className="flex items-center justify-between gap-2">
                {selection && (
                    <RowCheckbox
                        touch
                        row={row}
                        chosen={selection.chosen}
                        rights={selection.rights}
                        onToggle={selection.onToggle}
                    />
                )}
                <Link
                    href={show(row.id)}
                    className="me-auto inline-flex min-h-11 min-w-11 items-center font-bold text-primary underline-offset-4 hover:underline"
                >
                    <LtrText>{row.number}</LtrText>
                </Link>
                <StatusBadge
                    status={row.status.value}
                    label={row.status.label}
                />
            </div>
            <div>
                {row.person_name ?? '—'}
                {selection && (
                    <RowNote
                        row={row}
                        chosen={selection.chosen}
                        rights={selection.rights}
                    />
                )}
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <span>{row.governorate ?? '—'}</span>
                <LtrText>{row.letter_date}</LtrText>
            </div>
            <Amount amount={row.amount} currency={row.currency_label} />
            {actions && (
                <RowActions
                    row={row}
                    rules={actions.rules}
                    kit={studyRowKit}
                    onAsk={actions.onAsk}
                    onDelete={actions.onDelete}
                />
            )}
        </li>
    );
}

/** Paging and sorting never narrow a list; the date basis narrows nothing until a period is set. */
const IGNORED_WITHOUT_PERIOD = [
    'page',
    'per_page',
    'sort',
    'dir',
    'date_basis',
];

type Query = Record<string, string | number | null | undefined>;

/** The query without the empty values, so the URL carries only what is in use. */
const compact = (query: Query): Record<string, string | number> =>
    Object.fromEntries(
        Object.entries(query).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== undefined && entry[1] !== '',
        ),
    );

export default function CaseStudiesIndex({
    studies,
    filters,
    sort,
    dir,
    options,
    can,
    recipient_set: recipientSet,
    searchError,
    send_notes: sendNotes,
    status,
    print,
}: Props) {
    const { busy, typed, go } = useListVisit(index.url());
    const confirm = useConfirm();
    const [chosen, setChosen] = useState<Row[]>([]);
    const [asking, setAsking] = useState(false);
    // The study whose icon asked for a letter: one dialog for the page, not one per row.
    const [askedId, setAskedId] = useState<number | null>(null);
    // The same for the study the delete icon was pressed on.
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const deleting = studies.data.find((row) => row.id === deletingId);
    const [bulkDeleting, setBulkDeleting] = useState(false);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [sending, setSending] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    // A new filter starts a new selection; paging and sorting keep it, whole rows included.
    const scope = filterScopeKey(filters);
    const [seenScope, setSeenScope] = useState(scope);

    if (scope !== seenScope) {
        setSeenScope(scope);
        setChosen([]);
    }

    const [number, setNumber] = useSyncedState(
        String(filters.outgoing_number ?? ''),
    );
    const [year, setYear] = useSyncedState(String(filters.outgoing_year ?? ''));
    const [search, setSearch] = useSyncedState(String(filters.search ?? ''));
    // The basis only says which date the period reads, so it counts once a period is set.
    const hasPeriod = Boolean(filters.date_from || filters.date_to);
    const active = countActiveFilters(
        filters,
        hasPeriod ? undefined : IGNORED_WITHOUT_PERIOD,
    );
    // The export follows the filters the table shows, not what is half-typed in the boxes.
    const exportUrl = exportRoute.url({ query: compact(filters) });

    /** Today's filters, sorting and page size, with the changes of one filter. */
    const query = (patch: Query = {}) =>
        compact({
            ...filters,
            outgoing_number: number,
            outgoing_year: year,
            search,
            sort,
            dir,
            per_page: studies.per_page,
            ...patch,
        });

    const set = (key: string) => (value: string | null) =>
        go(query({ [key]: value }));

    const clear = () => {
        setNumber('');
        setYear('');
        setSearch('');
        go(compact({ sort, dir, per_page: studies.per_page }));
    };

    const toggleDate = () =>
        go(
            query({
                sort: 'letter_date',
                dir: dir === 'desc' ? 'asc' : 'desc',
            }),
        );

    const toPage = (page: number) => go(query({ page }));

    const toggle = (row: Row, checked: boolean) =>
        setChosen(
            checked
                ? [...chosen, row]
                : chosen.filter((other) => other.id !== row.id),
        );
    // A row can be ticked for a letter or for a delete: a user with either permission gets the tick boxes.
    const rights: SelectionRights = {
        letter: can.correspond,
        delete: can.delete,
        deleteDisbursed: can.delete_disbursed,
    };
    const selectable = can.correspond || can.delete;
    const selection: Selection | null = selectable
        ? { chosen, rights, onToggle: toggle }
        : null;

    const rules: RowActionRules = {
        canPrint: can.print,
        canCorrespond: can.correspond,
        canUpdate: can.update,
        canDelete: can.delete,
        canDeleteDisbursed: can.delete_disbursed,
        canDisburse: can.disburse,
        canViewLetters: can.view_letters,
        recipientSet,
        notes: sendNotes,
    };
    const actions: Actions | null = hasRowActions(rules)
        ? { rules, onAsk: setAskedId, onDelete: setDeletingId }
        : null;

    const posting = useRef(false);

    /** One study asks for a confirmation; two or more become one group letter, after a confirmation. */
    const send = async () => {
        const [first] = chosen;

        if (chosen.length === 1) {
            setAsking(true);

            return;
        }

        // A fast second confirm must not post again: each post takes a new outgoing number.
        if (posting.current) {
            return;
        }

        posting.current = true;

        // Only a started post keeps the guard (its onFinish clears it); a cancelled or thrown confirm releases it.
        let started = false;

        try {
            const confirmed = await confirm({
                title: `إنشاء مراسلة جماعية لعدد ${chosen.length}؟`,
                description:
                    'يُحجز رقم الصادر ولا يمكن إعادة استخدامه. وإذا عُدّلت دراسة تم صرفها بعد ذلك تتحدّث المراسلة بنفس رقمها.',
                confirmLabel: 'إنشاء وتنزيل',
                confirmIcon: actionIcons.confirm,
                tone: 'warning',
            });

            if (!confirmed) {
                return;
            }

            router.post(
                storeCorrespondence.url(),
                {
                    kind: 'group',
                    study_ids: chosen.map((row) => row.id),
                    // The letter may mix governorates (2026-12-22); the currency is the one thing they share.
                    currency: first.currency,
                    return: 'back',
                },
                {
                    preserveScroll: true,
                    onStart: () => {
                        setSending(true);
                        setProblem(null);
                    },
                    onFinish: () => {
                        posting.current = false;
                        setSending(false);
                    },
                    onError: (errors) =>
                        setProblem(Object.values(errors)[0] ?? null),
                    onSuccess: () => setChosen([]),
                },
            );
            started = true;
        } finally {
            if (!started) {
                posting.current = false;
            }
        }
    };

    useLastPageRedirect(
        studies.page,
        studies.last_page,
        studies.total,
        (page) => go(query({ page })),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="دراسات الحالة" />
            <PageContainer>
                <PageHeader
                    title="دراسات الحالة"
                    description="الدراسات المسجلة مع حالتها. كل مبلغ يظهر بعملته ولا تُجمع العملتان."
                    actions={
                        (can.create || can.export || can.import || can.monthly_sheet) && (
                            <>
                                {can.create && (
                                    <Button asChild className="min-h-11">
                                        <Link href={create()}>
                                            <ActionIcon name="add" />
                                            إضافة دراسة حالة
                                        </Link>
                                    </Button>
                                )}
                                {can.import && (
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="min-h-11"
                                    >
                                        <Link href={importCreate()}>
                                            <ActionIcon name="upload" />
                                            استيراد دراسات حالة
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
                                {can.monthly_sheet && (
                                    <Button
                                        variant="outline"
                                        icon={actionIcons.exportExcel}
                                        className="min-h-11"
                                        onClick={() => setSheetOpen(true)}
                                    >
                                        كشف شهري
                                    </Button>
                                )}
                            </>
                        )
                    }
                />

                {status && <AppAlert tone="success">{status}</AppAlert>}
                <LetterDownload id={print} />
                {problem && <AppAlert tone="error">{problem}</AppAlert>}

                {filters.import_id && (
                    <AppAlert tone="info">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span>
                                المعروض هو دراسات دفعة الاستيراد رقم{' '}
                                {filters.import_id}.
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                icon={actionIcons.clearFilters}
                                onClick={() => set('import_id')(null)}
                            >
                                عرض كل الدراسات
                            </Button>
                        </div>
                    </AppAlert>
                )}

                <FilterBar
                    compact
                    activeCount={active}
                    onClear={clear}
                    search={
                        <CaseStudySearchBox
                            value={search}
                            error={searchError}
                            onChange={(value) => {
                                setSearch(value);
                                typed(query({ search: value }));
                            }}
                        />
                    }
                >
                    <FilterSelect
                        label="الحالة"
                        value={filters.status}
                        options={options.statuses}
                        onChange={set('status')}
                    />
                    <FilterSelect
                        label="العملة"
                        value={filters.currency}
                        options={options.currencies}
                        onChange={set('currency')}
                    />
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id}
                        options={toOptions(options.governorates)}
                        onChange={set('governorate_id')}
                    />
                    <FilterSelect
                        label="المُنشئ"
                        value={filters.creator_id}
                        options={toOptions(options.creators)}
                        onChange={set('creator_id')}
                    />
                    <FilterSelect
                        label="الجهة المرسلة"
                        value={filters.sender}
                        options={[
                            ...toOptions(options.committees),
                            { value: 'other', label: 'أخرى' },
                        ]}
                        onChange={set('sender')}
                    />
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
                                }),
                            )
                        }
                    />
                    <FilterText
                        label="رقم الصادر"
                        numeric
                        value={number}
                        onChange={(value) => {
                            setNumber(value);
                            typed(query({ outgoing_number: value }));
                        }}
                    />
                    <FilterText
                        label="سنة الصادر (اختياري)"
                        numeric
                        value={year}
                        onChange={(value) => {
                            setYear(value);
                            typed(query({ outgoing_year: value }));
                        }}
                    />
                </FilterBar>

                {busy ? (
                    <TableSkeleton
                        rows={Math.min(studies.per_page, 20)}
                        columns={(selectable ? 8 : 7) + (actions ? 1 : 0)}
                    />
                ) : studies.data.length === 0 ? (
                    <EmptyState
                        kind={active > 0 ? 'filtered' : 'none'}
                        title={
                            active > 0
                                ? 'لا توجد دراسات مطابقة'
                                : 'لا توجد دراسات بعد'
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
                                    {selectable && (
                                        <Th className="w-12">
                                            <Checkbox
                                                aria-label="تحديد كل دراسات الصفحة"
                                                checked={pageFullyChosen(
                                                    studies.data,
                                                    chosen,
                                                    rights,
                                                )}
                                                onCheckedChange={(value) =>
                                                    setChosen(
                                                        togglePageSelection(
                                                            studies.data,
                                                            chosen,
                                                            value === true,
                                                            rights,
                                                        ),
                                                    )
                                                }
                                            />
                                        </Th>
                                    )}
                                    <Th className="w-24">رقم الصادر</Th>
                                    <Th className="min-w-48">الاسم</Th>
                                    <Th className="w-28 text-end">المبلغ</Th>
                                    <Th className="w-28">الحالة</Th>
                                    <Th>المحافظة</Th>
                                    <Th>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            icon={actionIcons.sort}
                                            onClick={toggleDate}
                                        >
                                            تاريخ الكتاب
                                        </Button>
                                    </Th>
                                    <Th className={CREATOR_CELL}>المُنشئ</Th>
                                    {actions && <Th>إجراءات</Th>}
                                </tr>
                            </thead>
                            <tbody>
                                {studies.data.map((row) => (
                                    <ClickableRow
                                        key={row.id}
                                        href={show.url(row.id)}
                                    >
                                        {selection && (
                                            <Td>
                                                <RowCheckbox
                                                    row={row}
                                                    chosen={chosen}
                                                    rights={rights}
                                                    onToggle={toggle}
                                                />
                                            </Td>
                                        )}
                                        <Td>
                                            <Link
                                                href={show(row.id)}
                                                className="inline-flex min-h-11 min-w-11 items-center text-primary underline-offset-4 hover:underline"
                                            >
                                                <LtrText>{row.number}</LtrText>
                                            </Link>
                                        </Td>
                                        <Td>
                                            {row.person_name ?? '—'}
                                            {selection && (
                                                <RowNote
                                                    row={row}
                                                    chosen={chosen}
                                                    rights={rights}
                                                />
                                            )}
                                        </Td>
                                        <Td className="text-end">
                                            <Amount
                                                amount={row.amount}
                                                currency={row.currency_label}
                                            />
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
                                        <Td className={CREATOR_CELL}>
                                            {row.creator ?? '—'}
                                        </Td>
                                        {actions && (
                                            <Td>
                                                <RowActions
                                                    row={row}
                                                    rules={actions.rules}
                                                    kit={studyRowKit}
                                                    onAsk={actions.onAsk}
                                                    onDelete={actions.onDelete}
                                                />
                                            </Td>
                                        )}
                                    </ClickableRow>
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={studies.data}
                            renderItem={(row) => (
                                <RowCard
                                    key={row.id}
                                    row={row}
                                    selection={selection}
                                    actions={actions}
                                />
                            )}
                            className="flex flex-col gap-3"
                        />
                    </>
                )}

                {chosen.length > 0 && (
                    <SelectionBar
                        count={chosen.length}
                        busy={sending}
                        recipientSet={recipientSet}
                        canSend={can.correspond}
                        canDelete={can.delete}
                        sendBlocked={sendBlockedReason(chosen)}
                        onSend={send}
                        onDelete={() => setBulkDeleting(true)}
                        onClear={() => setChosen([])}
                    />
                )}

                <ListPager
                    noun="الدراسات"
                    total={studies.total}
                    page={studies.page}
                    lastPage={studies.last_page}
                    onPage={toPage}
                    perPage={studies.per_page}
                    perPageOptions={PER_PAGE_OPTIONS}
                    onPerPage={(perPage) =>
                        go(query({ per_page: perPage, page: null }))
                    }
                />
            </PageContainer>
            {chosen.length === 1 && (
                <CorrespondenceConfirmDialog
                    studyId={chosen[0].id}
                    open={asking}
                    onOpenChange={setAsking}
                    onCreated={() => setChosen([])}
                />
            )}
            {askedId !== null && (
                <CorrespondenceConfirmDialog
                    studyId={askedId}
                    open
                    onOpenChange={(open) => !open && setAskedId(null)}
                />
            )}
            {bulkDeleting && chosen.length > 0 && (
                <BulkDeleteDialog
                    chosen={chosen}
                    open
                    onOpenChange={(open) => !open && setBulkDeleting(false)}
                    onDone={() => {
                        setBulkDeleting(false);
                        setChosen([]);
                    }}
                />
            )}
            {deleting && (
                <DeleteStudyDialog
                    study={{
                        id: deleting.id,
                        status: deleting.status.value,
                        amount: deleting.amount,
                        currency_label: deleting.currency_label,
                    }}
                    open
                    fromList
                    onOpenChange={(open) => !open && setDeletingId(null)}
                />
            )}
            {can.monthly_sheet && (
                <MonthlySheetDialog
                    open={sheetOpen}
                    onOpenChange={setSheetOpen}
                    options={options}
                    filters={filters}
                />
            )}
        </AppLayout>
    );
}
