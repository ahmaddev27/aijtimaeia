import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { DataTable } from '@/components/data-table';
import { DateTimeText } from '@/components/date-time-text';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { LinkPager } from '@/components/list-pager';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { toast } from '@/hooks/use-toast';
import { actionIcons } from '@/lib/action-icons';
import { REVEAL_MS } from '@/lib/intake-codes';
import { postJson, requestMessage } from '@/lib/intake-requests';
import type { AppColumnDef } from '@/lib/table-features';
import {
    note as noteRoute,
    reveal as revealRoute,
    revoke as revokeRoute,
} from '@/routes/admin/intake-tickets';
import type { Ticket, TicketPage, TicketStatusValue } from './types';

const BADGE: Record<
    TicketStatusValue,
    'success' | 'warning' | 'neutral' | 'danger'
> = {
    active: 'success',
    expired: 'warning',
    used: 'neutral',
    revoked: 'danger',
};

type Props = {
    tickets: TicketPage;
    busy: boolean;
    emptyFiltered: boolean;
    onOpenTimeline: (id: number) => void;
};

/** A name or time with a second muted line, or one dash when there is nothing. */
function Stamp({ name, at }: { name?: string | null; at?: string | null }) {
    if (!name && !at) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="grid gap-0.5">
            {name && <span>{name}</span>}
            <DateTimeText
                value={at}
                className="text-xs text-muted-foreground"
            />
        </span>
    );
}

function UsedBy({ ticket }: { ticket: Ticket }) {
    const used = ticket.used;

    if (!used) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="grid gap-0.5">
            <span>{used.person?.name ?? '—'}</span>
            {used.person?.national_id && (
                <bdi dir="ltr" className="text-xs tabular-nums">
                    {used.person.national_id}
                </bdi>
            )}
            {used.request_id !== null && (
                <span className="text-xs text-muted-foreground">
                    طلب رقم {used.request_id}
                </span>
            )}
            <DateTimeText
                value={used.at}
                className="text-xs text-muted-foreground"
            />
        </span>
    );
}

export function TicketTable({
    tickets,
    busy,
    emptyFiltered,
    onOpenTimeline,
}: Props) {
    const [revealed, setRevealed] = useState<Record<number, string>>({});
    const [loadingId, setLoadingId] = useState<number | null>(null);
    const [editing, setEditing] = useState<Ticket | null>(null);
    const noteExit = useDialogExit(editing);
    const timers = useRef<number[]>([]);
    const [, copy] = useClipboard();

    useEffect(() => {
        const pending = timers.current;

        return () => pending.forEach((timer) => window.clearTimeout(timer));
    }, []);

    const hide = (id: number) =>
        setRevealed((current) =>
            Object.fromEntries(
                Object.entries(current).filter(([key]) => Number(key) !== id),
            ),
        );

    const reveal = async (id: number) => {
        setLoadingId(id);

        try {
            const result = await postJson<{ code: string }>(
                revealRoute.url(id),
            );

            setRevealed((current) => ({ ...current, [id]: result.code }));
            timers.current.push(window.setTimeout(() => hide(id), REVEAL_MS));
        } catch (failure) {
            toast.error(requestMessage(failure));
        } finally {
            setLoadingId(null);
        }
    };

    const copyCode = async (code: string) => {
        if (await copy(code)) {
            toast.success('نُسخ الرقم.');

            return;
        }

        toast.error('تعذّر النسخ.');
    };

    const columns: AppColumnDef<Ticket>[] = [
        {
            header: 'رقم التذكرة',
            id: 'code',
            cell: ({ row }) => {
                const code = revealed[row.original.id];

                if (code) {
                    return (
                        <span className="inline-flex items-center gap-2">
                            <bdi dir="ltr" className="font-mono tabular-nums">
                                {code}
                            </bdi>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                icon={actionIcons.copy}
                                aria-label="نسخ الرقم"
                                onClick={() => void copyCode(code)}
                            />
                        </span>
                    );
                }

                return row.original.status.value === 'active' ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        icon={actionIcons.view}
                        loading={loadingId === row.original.id}
                        onClick={() => void reveal(row.original.id)}
                    >
                        عرض الرقم
                    </Button>
                ) : (
                    <span className="text-muted-foreground">••••••</span>
                );
            },
        },
        {
            header: 'الحالة',
            id: 'status',
            cell: ({ row }) => (
                <Badge variant={BADGE[row.original.status.value]}>
                    {row.original.status.label}
                </Badge>
            ),
        },
        {
            header: 'تنتهي في',
            id: 'expires_at',
            cell: ({ row }) => (
                <DateTimeText value={row.original.expires_at} />
            ),
        },
        {
            header: 'ولّدها',
            id: 'generated',
            cell: ({ row }) => (
                <Stamp
                    name={row.original.generated.by}
                    at={row.original.generated.at}
                />
            ),
        },
        {
            header: 'استعملها',
            id: 'used',
            cell: ({ row }) => <UsedBy ticket={row.original} />,
        },
        {
            header: 'ألغاها',
            id: 'revoked',
            cell: ({ row }) => (
                <Stamp
                    name={
                        row.original.revoked && !row.original.revoked.by
                            ? 'تلقائياً'
                            : row.original.revoked?.by
                    }
                    at={row.original.revoked?.at}
                />
            ),
        },
        {
            header: 'المحاولات الفاشلة',
            id: 'failed',
            cell: ({ row }) =>
                row.original.failed_attempts > 0 ? (
                    <span className="grid gap-0.5">
                        <span className="tabular-nums">
                            {row.original.failed_attempts}
                        </span>
                        <DateTimeText
                            value={row.original.last_failed_at}
                            className="text-xs text-muted-foreground"
                        />
                    </span>
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        {
            header: 'ملاحظة',
            id: 'note',
            cell: ({ row }) => row.original.note ?? '—',
        },
        {
            header: 'إجراء',
            id: 'actions',
            cell: ({ row }) => (
                <span className="inline-flex gap-2">
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        icon={actionIcons.history}
                        aria-label="سجل التذكرة"
                        onClick={() => onOpenTimeline(row.original.id)}
                    />
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        icon={actionIcons.edit}
                        aria-label="تعديل الملاحظة"
                        onClick={() => setEditing(row.original)}
                    />
                    {row.original.status.value === 'active' && (
                        <RevokeButton id={row.original.id} />
                    )}
                </span>
            ),
        },
    ];

    return (
        <>
            <DataTable
                columns={columns}
                data={tickets.data}
                isLoading={busy}
                emptyKind={emptyFiltered ? 'filtered' : 'none'}
                emptyTitle={
                    emptyFiltered ? 'لا توجد تذاكر مطابقة' : 'لا توجد تذاكر'
                }
            />
            <LinkPager links={tickets.meta.links} />

            {noteExit.value && (
                <NoteDialog
                    key={noteExit.session}
                    open={noteExit.open}
                    ticket={noteExit.value}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function RevokeButton({ id }: { id: number }) {
    const [processing, setProcessing] = useState(false);

    return (
        <Button
            type="button"
            size="icon"
            variant="soft-destructive"
            icon={actionIcons.revoke}
            aria-label="إلغاء التذكرة"
            loading={processing}
            onClick={() =>
                router.post(
                    revokeRoute.url(id),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                    },
                )
            }
        />
    );
}

function NoteDialog({
    open,
    ticket,
    onClose,
}: {
    open: boolean;
    ticket: Ticket;
    onClose: () => void;
}) {
    const { errors } = usePage().props;
    const [note, setNote] = useState(ticket.note ?? '');
    const [processing, setProcessing] = useState(false);

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !next && onClose()}
            title="ملاحظة التذكرة"
            description="مثلاً لمن أُرسلت. لا تظهر الملاحظة لصاحب الطلب."
            processing={processing}
            onSubmit={(event) => {
                event.preventDefault();
                router.patch(
                    noteRoute.url(ticket.id),
                    { note },
                    {
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                        onSuccess: onClose,
                    },
                );
            }}
        >
            <FormField
                label="الملاحظة"
                htmlFor="intake-note"
                error={errors.note}
            >
                <Input
                    id="intake-note"
                    value={note}
                    maxLength={200}
                    onChange={(event) => setNote(event.target.value)}
                />
            </FormField>
        </FormDialog>
    );
}
