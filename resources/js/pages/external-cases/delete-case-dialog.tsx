import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useBusy } from '@/hooks/use-busy';
import { destroy } from '@/routes/external-cases';

/** The longest reason the server accepts (ExternalCaseDeletionService::REASON_MAX). */
export const REASON_MAX = 500;

export type DeletedCase = {
    id: number;
    status: string;
    amount: string | null;
    currency_label: string | null;
    /** Whether the case is in a batch, whatever its status (a rejected case keeps its batch). */
    in_batch: boolean;
};

const RESERVED = 'يبقى رقم الصادر محجوزاً ولا يُعاد استخدامه.';

/** What the delete does, said plainly for the status: a disbursed case gives its money back, a case in a batch (any status) leaves it. */
export function describeDelete(row: DeletedCase): string {
    if (row.status === 'disbursed') {
        const paid = `${row.amount ?? ''} ${row.currency_label ?? ''}`.trim();

        return `ستُحذف الحالة التي تم صرفها، وسيعود مبلغها (${paid}) إلى الموازنة التي صُرف منها في شهر الصرف نفسه، وتُخرج من كشفها وتُحذف معها مراسلتها إن وُجدت. ${RESERVED}`;
    }

    if (row.in_batch) {
        return `ستُحذف الحالة وتخرج من كشفها، ويبقى الكشف بباقي حالاته وبرقمه (ويُحذف إن كانت آخر حالاته). ${RESERVED}`;
    }

    return `ستُحذف الحالة. ${RESERVED}`;
}

/**
 * The confirmation before a humanitarian case is deleted, one wording for the case page and the list. From the list
 * (`fromList`) the server brings the user back to the same filters and page; from the case page, which no longer
 * exists afterwards, it goes to the list. A disbursed case asks for the reason as well.
 */
export function DeleteCaseDialog({
    row,
    open,
    onOpenChange,
    fromList = false,
}: {
    row: DeletedCase;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    fromList?: boolean;
}) {
    const removal = useBusy();
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | undefined>();
    const disbursed = row.status === 'disbursed';
    // A reason typed for one question must not wait in the page for the next one.
    const close = (next: boolean) => {
        if (!next) {
            setReason('');
            setError(undefined);
        }

        onOpenChange(next);
    };
    const data = {
        ...(fromList ? { return: 'list' } : {}),
        ...(reason.trim() === '' ? {} : { reason: reason.trim() }),
    };

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={close}
            onConfirm={() =>
                router.delete(destroy.url(row.id), {
                    ...removal.handlers,
                    data,
                    preserveScroll: fromList,
                    onSuccess: () => close(false),
                    onError: (errors) => {
                        const first =
                            errors.reason ??
                            errors.status ??
                            Object.values(errors)[0];

                        if (!first) {
                            close(false);

                            return;
                        }

                        setError(first);

                        // Someone disbursed the case while this dialog was open: reload so it asks for the reason.
                        if (errors.reason && !disbursed) {
                            router.reload();
                        }
                    },
                })
            }
            processing={removal.busy}
            confirmDisabled={disbursed && reason.trim() === ''}
            title="حذف الحالة"
            description={describeDelete(row)}
            confirmLabel="حذف"
            destructive
        >
            {disbursed && (
                <div className="space-y-2">
                    <Label htmlFor="delete-case-reason">سبب الحذف</Label>
                    <Textarea
                        id="delete-case-reason"
                        value={reason}
                        maxLength={REASON_MAX}
                        required
                        onChange={(event) => setReason(event.target.value)}
                    />
                </div>
            )}
            <InputError message={error} />
        </ConfirmDialog>
    );
}
