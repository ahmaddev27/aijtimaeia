import { Head, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useId, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable } from '@/components/data-table';
import { DownloadButton } from '@/components/download-button';
import { FilterBar, FilterField, FilterSelect } from '@/components/filter-bar';
import { OptionSelect } from '@/components/option-select';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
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
import { QuotaDialog } from './quota-dialog';
import { TicketTable } from './ticket-table';
import type { Option, OverviewRow, TicketFilters, TicketPage } from './types';

type Props = {
    period: string;
    months: Option[];
    overview: OverviewRow[];
    filters: TicketFilters;
    statuses: Option[];
    tickets: TicketPage | null;
    maxPerRequest: number;
    codeDigits: number;
};

type Query = Record<string, string | number>;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'تذاكر الطلبات', href: index() },
];

type CountKey =
    | 'quota'
    | 'generated'
    | 'remaining'
    | 'active'
    | 'used'
    | 'expired'
    | 'revoked';

const numberColumn = (
    header: string,
    key: CountKey,
): ColumnDef<OverviewRow> => ({
    header,
    id: key,
    cell: ({ row }) => row.original[key],
});

const compact = (query: Record<string, string | number | null>): Query =>
    Object.fromEntries(
        Object.entries(query).filter(
            ([, value]) => value !== null && value !== '',
        ),
    ) as Query;

export default function IntakeTicketsIndex(props: Props) {
    const { period, months, overview, filters, statuses, tickets, codeDigits } =
        props;
    const { auth } = usePage().props;
    const canSetQuota = auth.permissions.includes('intake_tickets.set_quota');
    const [quotaFor, setQuotaFor] = useState<OverviewRow | null>(null);
    const [generateFor, setGenerateFor] = useState<OverviewRow | null>(null);
    const [confirmRevokeAll, setConfirmRevokeAll] = useState(false);
    const quotaExit = useDialogExit(quotaFor);
    const generateExit = useDialogExit(generateFor);
    const [code, setCode] = useSyncedState(filters.code ?? '');
    const codeId = useId();
    const { busy, handlers } = useBusy();
    const revoking = useBusy();
    const selected = overview.find((row) => row.id === filters.governorate_id);

    const visit = (query: Record<string, string | number | null>) =>
        router.get(index.url(), compact({ period, ...query }), {
            preserveState: true,
            preserveScroll: true,
            ...handlers,
        });

    const scope = (governorateId: number | null) => ({
        governorate_id: governorateId,
        status: filters.status,
        code: filters.code,
    });

    // Only a complete number (or an emptied box) asks the server: typing never fires a request per digit.
    const searchByCode = (typed: string, governorateId: number) => {
        const complete = searchableCode(typed, codeDigits);

        setCode(typed);

        if (complete !== null || typed === '') {
            visit({ ...scope(governorateId), code: complete });
        }
    };

    const columns: ColumnDef<OverviewRow>[] = [
        {
            header: 'المحافظة',
            id: 'name',
            cell: ({ row }) => row.original.name,
        },
        numberColumn('الحصة', 'quota'),
        numberColumn('المولّد', 'generated'),
        numberColumn('المتبقي', 'remaining'),
        numberColumn('الفعّالة', 'active'),
        numberColumn('المستعملة', 'used'),
        numberColumn('المنتهية', 'expired'),
        numberColumn('الملغاة', 'revoked'),
        {
            header: 'إجراء',
            id: 'actions',
            cell: ({ row }) => (
                <span className="inline-flex flex-wrap gap-2">
                    {canSetQuota && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            icon={actionIcons.settings}
                            onClick={() => setQuotaFor(row.original)}
                        >
                            الحصة
                        </Button>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        icon={actionIcons.ticket}
                        disabled={row.original.remaining === 0}
                        onClick={() => setGenerateFor(row.original)}
                    >
                        توليد
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        icon={actionIcons.view}
                        onClick={() => visit(scope(row.original.id))}
                    >
                        التذاكر
                    </Button>
                </span>
            ),
        },
    ];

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
                    description={`لكل محافظة حصة شهرية من التذاكر. التذكرة رقم من ${codeDigits} خانات تصلح لمرة واحدة.`}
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

                <DataTable
                    columns={columns}
                    data={overview}
                    isLoading={busy}
                    emptyTitle="لا توجد محافظات"
                />

                {selected && tickets && (
                    <section className="space-y-4">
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

                        <FilterBar
                            activeCount={
                                Number(filters.status !== null) +
                                Number(filters.code !== null)
                            }
                            onClear={() => {
                                setCode('');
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
                        </FilterBar>

                        <TicketTable
                            tickets={tickets}
                            busy={busy}
                            emptyFiltered={
                                filters.status !== null ||
                                filters.code !== null
                            }
                        />
                    </section>
                )}
            </PageContainer>

            {quotaExit.value && (
                <QuotaDialog
                    key={quotaExit.session}
                    open={quotaExit.open}
                    row={quotaExit.value}
                    period={period}
                    onClose={() => setQuotaFor(null)}
                />
            )}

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
                description={`ستُلغى كل التذاكر الفعّالة لـ ${selected?.name ?? ''} في هذا الشهر ولا يمكن التراجع. التذاكر الملغاة تبقى محسوبة من الحصة.`}
                confirmLabel="إلغاء التذاكر"
                confirmIcon={actionIcons.revoke}
                destructive
            />
        </AppLayout>
    );
}
