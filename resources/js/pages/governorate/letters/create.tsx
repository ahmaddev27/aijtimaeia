import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterText } from '@/components/filter-bar';
import { FormField } from '@/components/form-field';
import { ListPager } from '@/components/list-pager';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/hooks/use-confirm';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import { useListVisit } from '@/hooks/use-list-visit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { create, index, store } from '@/routes/governorate/letters';
import type { BreadcrumbItem } from '@/types';
import { ProposalList } from './proposal-list';
import { applyToEmpty, incompleteIds, proposalOf } from './proposals';
import type { Proposal, ProposalMap } from './proposals';
import { SelectionList } from './selection-list';
import { MAX_LETTER_REQUESTS, NOTE_MAX } from './types';
import type { Paged, SendableRequest } from './types';

type Props = {
    requests: Paged<SendableRequest>;
    filters: { q?: string };
    currencies: ComboboxOption[];
};

type Errors = Record<string, string | undefined>;

type Query = Record<string, string | number>;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الكتب المرسلة', href: index() },
    { title: 'كتاب جديد', href: create() },
];

/** The query without the empty values, so the URL carries only what is in use. */
const compact = (query: Query): Query =>
    Object.fromEntries(Object.entries(query).filter(([, v]) => v !== ''));

export default function GovernorateLettersCreate({
    requests,
    filters,
    currencies,
}: Props) {
    const confirm = useConfirm();
    const { busy, typed, go } = useListVisit(create.url());
    const [search, setSearch] = useSyncedState(filters.q ?? '');
    const form = useForm<{
        request_ids: number[];
        proposals: Proposal[];
        note: string;
    }>({
        request_ids: [],
        proposals: [],
        note: '',
    });
    // Whole rows, not ids: a choice made on another page or search stays visible and countable.
    const [chosen, setChosen] = useState<SendableRequest[]>([]);
    // What is typed for each chosen request, kept across pages and searches like the choice itself.
    const [proposals, setProposals] = useState<ProposalMap>({});
    const [showMissing, setShowMissing] = useState(false);
    const orderedIds = chosen.map((row) => row.id);
    const chosenIds = new Set(orderedIds);
    const incomplete = incompleteIds(orderedIds, proposals).length;
    const overLimit = chosen.length > MAX_LETTER_REQUESTS;
    const searching = (filters.q ?? '') !== '';

    const query = (patch: Query = {}) => compact({ q: search, ...patch });

    const clear = () => {
        setSearch('');
        go({});
    };

    const toggle = (row: SendableRequest, checked: boolean) =>
        setChosen((current) => {
            const others = current.filter((other) => other.id !== row.id);

            return checked ? [...others, row] : others;
        });

    const togglePage = (checked: boolean) =>
        setChosen((current) => {
            const pageIds = new Set(requests.data.map((row) => row.id));
            const others = current.filter((row) => !pageIds.has(row.id));

            return checked ? [...others, ...requests.data] : others;
        });

    const remove = (id: number) =>
        setChosen((current) => current.filter((row) => row.id !== id));

    const change = (id: number, patch: Partial<Proposal>) =>
        setProposals((current) => ({
            ...current,
            [id]: { ...proposalOf(current, id), ...patch },
        }));

    const apply = (shared: Proposal) =>
        setProposals((current) => applyToEmpty(orderedIds, current, shared));

    useLastPageRedirect(
        requests.page,
        requests.last_page,
        requests.total,
        (page) => go(query({ page })),
    );

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        if (incomplete > 0) {
            setShowMissing(true);

            return;
        }

        const confirmed = await confirm({
            title: `إرسال كتاب بـ ${chosen.length} طلب إلى اللجنة؟`,
            description: 'سيُرسل الكتاب ولا يمكن تعديله بعد الإرسال',
            confirmLabel: 'إرسال للجنة',
            confirmIcon: actionIcons.confirm,
            tone: 'warning',
        });

        if (confirmed) {
            form.transform((data) => ({
                ...data,
                request_ids: orderedIds,
                proposals: orderedIds.map((id) => proposalOf(proposals, id)),
            }));
            form.post(store.url());
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="كتاب جديد" />
            <PageContainer>
                <PageHeader
                    title="كتاب جديد"
                    description={`اختر الطلبات المقبولة التي لم تُرسل بعد (حتى ${MAX_LETTER_REQUESTS} طلب في الكتاب الواحد).`}
                />

                <FilterBar
                    compact
                    activeCount={searching ? 1 : 0}
                    onClear={clear}
                >
                    <FilterText
                        label="بحث بالاسم"
                        value={search}
                        onChange={(value) => {
                            setSearch(value);
                            typed(compact({ q: value }));
                        }}
                    />
                </FilterBar>

                {requests.total === 0 && !busy ? (
                    <EmptyState
                        kind={searching ? 'filtered' : 'none'}
                        title={
                            searching
                                ? 'لا توجد طلبات مطابقة'
                                : 'لا توجد طلبات مقبولة بانتظار الإرسال'
                        }
                        description="اقبل الطلبات من صفحة طلبات المساعدة أولاً، ثم عد لإنشاء الكتاب."
                    />
                ) : (
                    <>
                        {busy ? (
                            <TableSkeleton rows={10} columns={5} />
                        ) : (
                            <SelectionList
                                rows={requests.data}
                                chosenIds={chosenIds}
                                onToggle={toggle}
                                onTogglePage={togglePage}
                            />
                        )}
                        <ListPager
                            noun="الطلبات"
                            total={requests.total}
                            page={requests.page}
                            lastPage={requests.last_page}
                            onPage={(page) => go(query({ page }))}
                        />
                    </>
                )}

                {(requests.total > 0 || chosen.length > 0) && (
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <ProposalList
                            chosen={chosen}
                            proposals={proposals}
                            currencies={currencies}
                            errors={form.errors as Errors}
                            showMissing={showMissing}
                            onChange={change}
                            onApply={apply}
                            onRemove={remove}
                        />

                        {(overLimit || form.errors.request_ids) && (
                            <AppAlert tone="error">
                                {form.errors.request_ids ??
                                    `لا يمكن أن يزيد الكتاب عن ${MAX_LETTER_REQUESTS} طلب.`}
                            </AppAlert>
                        )}

                        {showMissing && incomplete > 0 && (
                            <AppAlert tone="error">
                                اكتب المبلغ المقترح وعملته لكل طلب في الكتاب.
                            </AppAlert>
                        )}

                        <FormField
                            label="ملاحظة للجنة (اختياري)"
                            error={form.errors.note}
                            hint={`${form.data.note.length} / ${NOTE_MAX}`}
                        >
                            {(id) => (
                                <Textarea
                                    id={id}
                                    rows={4}
                                    maxLength={NOTE_MAX}
                                    value={form.data.note}
                                    onChange={(event) =>
                                        form.setData('note', event.target.value)
                                    }
                                />
                            )}
                        </FormField>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="submit"
                                className="min-h-11"
                                icon={actionIcons.confirm}
                                loading={form.processing}
                                disabled={
                                    chosen.length === 0 ||
                                    overLimit ||
                                    form.processing
                                }
                            >
                                إرسال للجنة ({chosen.length})
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={index()}>
                                    <ActionIcon name="cancel" />
                                    إلغاء
                                </Link>
                            </Button>
                        </div>
                    </form>
                )}
            </PageContainer>
        </AppLayout>
    );
}
