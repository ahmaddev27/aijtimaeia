import { Head, router } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DownloadButton } from '@/components/download-button';
import {
    DateRangeFilter,
    FilterBar,
    FilterField,
    FilterSelect,
} from '@/components/filter-bar';
import { OptionSelect } from '@/components/option-select';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBusy } from '@/hooks/use-busy';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { searchableCode } from '@/lib/intake-codes';
import { dashboard } from '@/routes';
import { index, revokeAll } from '@/routes/admin/intake-tickets';
import { download } from '@/routes/exports';
import type { BreadcrumbItem } from '@/types';
import { GenerateDialog } from './generate-dialog';
import { History } from './history';
import { Summary } from './summary';
import { TicketTable } from './ticket-table';
import { TimelinePanel } from './timeline-panel';
import type {
    BatchRow,
    Option,
    OverviewRow,
    TicketFilters,
    TicketPage,
    TimelineItem,
} from './types';

type Props = {
    period: string;
    months: Option[];
    overview: OverviewRow[];
    batches: BatchRow[];
    filters: TicketFilters;
    statuses: Option[];
    tickets: TicketPage | null;
    maxPerRequest: number;
    codeDigits: number;
    canFilterByPerson: boolean;
    ticketId: number | null;
    timeline?: TimelineItem[] | null;
};

type Query = Record<string, string | number>;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'تذاكر الطلبات', href: index() },
];

const compact = (query: Record<string, string | number | null>): Query =>
    Object.fromEntries(
        Object.entries(query).filter(
            ([, value]) => value !== null && value !== '',
        ),
    ) as Query;

export default function IntakeTicketsIndex(props: Props) {
    const {
        period,
        months,
        overview,
        batches,
        filters,
        statuses,
        tickets,
        codeDigits,
        canFilterByPerson,
        ticketId,
        timeline,
    } = props;
    const [viewKey, setViewKey] = useState<string | null>(null);
    const ticketsRef = useRef<HTMLElement>(null);
    const [generateFor, setGenerateFor] = useState<OverviewRow | null>(null);
    const [confirmRevokeAll, setConfirmRevokeAll] = useState(false);
    const generateExit = useDialogExit(generateFor);
    const [code, setCode] = useSyncedState(filters.code ?? '');
    const codeId = useId();
    const personId = useId();
    const [person, setPerson] = useSyncedState(filters.person ?? '');
    const { busy, handlers } = useBusy();
    const revoking = useBusy();
    const selected = overview.find((row) => row.id === filters.governorate_id);

    const visit = (
        query: Record<string, string | number | null>,
        onSuccess?: () => void,
    ) =>
        router.get(index.url(), compact({ period, ...query }), {
            preserveState: true,
            preserveScroll: true,
            onSuccess,
            ...handlers,
        });

    const scope = (governorateId: number | null) => ({
        governorate_id: governorateId,
        status: filters.status,
        code: filters.code,
        batch_id: filters.batch_id,
        person: filters.person,
        created_by: filters.created_by,
        used_from: filters.used_from,
        used_to: filters.used_to,
    });

    // The people who generated in this month and governorate: the list a generator is picked from.
    const creators: Option[] = Array.from(
        new Map(
            batches
                .filter(
                    (batch) =>
                        batch.created_by_id !== null && batch.created_by,
                )
                .map((batch) => [
                    String(batch.created_by_id),
                    batch.created_by as string,
                ]),
        ),
        ([value, label]) => ({ value, label }),
    );

    const exportQuery = (selectedId: number) => ({
        governorate_id: selectedId,
        period,
        ...compact({
            status: filters.status,
            batch_id: filters.batch_id,
            person: filters.person,
            created_by: filters.created_by,
            used_from: filters.used_from,
            used_to: filters.used_to,
            code: filters.code,
        }),
    });

    const scrollToTickets = () =>
        ticketsRef.current?.scrollIntoView({ behavior: 'smooth' });

    // A view asks for the tickets of one governorate, or of one generation of it.
    const view = (key: string, governorateId: number, batchId?: number) => {
        setViewKey(key);
        visit(
            { governorate_id: governorateId, batch_id: batchId ?? null },
            scrollToTickets,
        );
    };

    // Only a complete number (or an emptied box) asks the server: typing never fires a request per digit.
    const searchByCode = (typed: string, governorateId: number) => {
        const complete = searchableCode(typed, codeDigits);

        setCode(typed);

        if (complete !== null || typed === '') {
            visit({ ...scope(governorateId), code: complete });
        }
    };

    const doRevokeAll = () => {
        if (!selected) {
            return;
        }

        router.post(
            revokeAll.url(),
            { governorate_id: selected.id, period },
            {
                preserveScroll: true,
                onStart: revoking.handlers.onStart,
                onFinish: () => {
                    revoking.handlers.onFinish();
                    setConfirmRevokeAll(false);
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="تذاكر الطلبات" />

            <PageContainer>
                <PageHeader
                    title="تذاكر الطلبات"
                    description={`كل توليد يُسجَّل دفعةً في السجل. التذكرة رقم من ${codeDigits} خانات تصلح لمرة واحدة.`}
                />

                <div className="max-w-xs">
                    <FilterField label="الشهر" htmlFor="intake-period">
                        <OptionSelect
                            id="intake-period"
                            label="الشهر"
                            value={period}
                            options={months}
                            emptyLabel={null}
                            onValueChange={(next) =>
                                visit({
                                    period: next,
                                    governorate_id: filters.governorate_id,
                                })
                            }
                        />
                    </FilterField>
                </div>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        ما حصلت عليه كل محافظة وما استعملته
                    </h2>
                    <Summary
                        rows={overview}
                        isViewing={(row) => busy && viewKey === `g${row.id}`}
                        onGenerate={setGenerateFor}
                        onView={(row) => view(`g${row.id}`, row.id)}
                    />
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        سجل التوليد، الأحدث أولاً
                    </h2>
                    <History
                        batches={batches}
                        isViewing={(batch) =>
                            busy && viewKey === `b${batch.id}`
                        }
                        onView={(batch) =>
                            view(`b${batch.id}`, batch.governorate_id, batch.id)
                        }
                    />
                </section>

                {selected && tickets && (
                    <section ref={ticketsRef} className="scroll-mt-4 space-y-4">
                        <PageHeader
                            title={`تذاكر ${selected.name}`}
                            actions={
                                <>
                                    <DownloadButton
                                        variant="outline"
                                        icon={actionIcons.exportExcel}
                                        href={download.url(
                                            { type: 'intake_tickets' },
                                            {
                                                query: {
                                                    governorate_id: selected.id,
                                                    period,
                                                },
                                            },
                                        )}
                                    >
                                        تصدير Excel
                                    </DownloadButton>
                                    <DownloadButton
                                        variant="outline"
                                        icon={actionIcons.history}
                                        href={download.url(
                                            { type: 'intake_ticket_log' },
                                            { query: exportQuery(selected.id) },
                                        )}
                                    >
                                        تصدير السجل Excel
                                    </DownloadButton>
                                    <Button
                                        type="button"
                                        variant="soft-destructive"
                                        icon={actionIcons.revoke}
                                        disabled={
                                            selected.active + selected.expired ===
                                            0
                                        }
                                        onClick={() =>
                                            setConfirmRevokeAll(true)
                                        }
                                    >
                                        إلغاء كل الفعّالة
                                    </Button>
                                </>
                            }
                        />

                        {filters.batch_id !== null && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge variant="neutral">
                                    تذاكر دفعة واحدة فقط
                                </Badge>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    icon={actionIcons.clearFilters}
                                    onClick={() =>
                                        view(`g${selected.id}`, selected.id)
                                    }
                                >
                                    كل تذاكر المحافظة
                                </Button>
                            </div>
                        )}

                        <FilterBar
                            activeCount={
                                Number(filters.status !== null) +
                                Number(filters.code !== null) +
                                Number(filters.person !== null) +
                                Number(filters.created_by !== null) +
                                Number(filters.used_from !== null) +
                                Number(filters.used_to !== null)
                            }
                            onClear={() => {
                                setCode('');
                                setPerson('');
                                visit({ governorate_id: selected.id });
                            }}
                            compact
                            search={
                                <FilterField
                                    label="بحث برقم التذكرة"
                                    htmlFor={codeId}
                                >
                                    <Input
                                        id={codeId}
                                        value={code}
                                        inputMode="numeric"
                                        maxLength={codeDigits}
                                        placeholder={`الرقم كاملاً (${codeDigits} خانات)`}
                                        className="min-h-11"
                                        onChange={(event) =>
                                            searchByCode(
                                                event.target.value,
                                                selected.id,
                                            )
                                        }
                                    />
                                </FilterField>
                            }
                        >
                            <FilterSelect
                                label="الحالة"
                                value={filters.status ?? undefined}
                                options={statuses}
                                onChange={(status) =>
                                    visit({ ...scope(selected.id), status })
                                }
                            />
                            <FilterSelect
                                label="ولّدها"
                                value={filters.created_by ?? undefined}
                                options={creators}
                                onChange={(createdBy) =>
                                    visit({
                                        ...scope(selected.id),
                                        created_by: createdBy,
                                    })
                                }
                            />
                            {canFilterByPerson && (
                                <FilterField
                                    label="هوية أو اسم من استعملها"
                                    htmlFor={personId}
                                >
                                    <Input
                                        id={personId}
                                        value={person}
                                        placeholder="اكتب ثم Enter"
                                        className="min-h-11"
                                        onChange={(event) =>
                                            setPerson(event.target.value)
                                        }
                                        onKeyDown={(event) =>
                                            event.key === 'Enter' &&
                                            visit({
                                                ...scope(selected.id),
                                                person: person.trim(),
                                            })
                                        }
                                    />
                                </FilterField>
                            )}
                            <DateRangeFilter
                                from={filters.used_from ?? undefined}
                                to={filters.used_to ?? undefined}
                                onChange={({ from, to }) =>
                                    visit({
                                        ...scope(selected.id),
                                        used_from: from,
                                        used_to: to,
                                    })
                                }
                            />
                        </FilterBar>

                        <TicketTable
                            tickets={tickets}
                            busy={busy}
                            emptyFiltered={
                                filters.status !== null ||
                                filters.code !== null ||
                                filters.person !== null ||
                                filters.created_by !== null ||
                                filters.used_from !== null ||
                                filters.used_to !== null
                            }
                            onOpenTimeline={(id) =>
                                visit({
                                    ...scope(selected.id),
                                    ticket_id: id,
                                })
                            }
                        />
                    </section>
                )}
            </PageContainer>

            <TimelinePanel
                open={ticketId !== null}
                timeline={timeline ?? null}
                onClose={() => visit({ ...scope(filters.governorate_id) })}
            />

            {generateExit.value && (
                <GenerateDialog
                    key={generateExit.session}
                    open={generateExit.open}
                    row={generateExit.value}
                    period={period}
                    serverLimit={props.maxPerRequest}
                    onClose={() => setGenerateFor(null)}
                />
            )}

            <ConfirmDialog
                open={confirmRevokeAll}
                onOpenChange={setConfirmRevokeAll}
                onConfirm={doRevokeAll}
                processing={revoking.busy}
                title="إلغاء كل التذاكر الفعّالة"
                description={`ستُلغى كل التذاكر الفعّالة لـ ${selected?.name ?? ''} في هذا الشهر ولا يمكن التراجع. التذاكر الملغاة تبقى محسوبة ضمن المولّد.`}
                confirmLabel="إلغاء التذاكر"
                confirmIcon={actionIcons.revoke}
                destructive
            />
        </AppLayout>
    );
}
