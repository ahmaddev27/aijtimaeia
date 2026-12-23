import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { LtrText } from '@/components/ltr-text';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useBusy } from '@/hooks/use-busy';
import { bulkDestroy } from '@/routes/case-studies';
import { REASON_MAX } from './delete-study-dialog';
import { summarizeDelete } from './selection';
import type { DeleteSummary, SelectableRow } from './selection';

/** What the dialog says before anything is deleted: the count, and for the paid ones where their money goes. */
export function describeBulkDelete(summary: DeleteSummary): string {
    const base = `ستُحذف ${summary.count} دراسة، ويبقى رقم الصادر محجوزاً ولا يُعاد استخدامه.`;

    if (summary.disbursed === 0) {
        return base;
    }

    const paid = `${base} منها ${summary.disbursed} «تم الصرف»: ستعود مبالغها إلى الموازنة التي صُرفت منها في شهر الصرف نفسه، وتُحذف معها مراسلاتها.`;

    return summary.letters === 0
        ? paid
        : `${paid} عدد المراسلات التي ستُحذف: ${summary.letters}.`;
}

/**
 * One confirmation for every ticked study: the count, how many were paid with their total per currency, and one
 * reason (required when any is paid) that the server saves for each. All or none: a refusal deletes nothing and
 * names the refused studies.
 */
export function BulkDeleteDialog({
    chosen,
    open,
    onOpenChange,
    onDone,
}: {
    chosen: SelectableRow[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onDone: () => void;
}) {
    const removal = useBusy();
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | undefined>();
    const summary = summarizeDelete(chosen);
    const needsReason = summary.disbursed > 0;
    const close = (next: boolean) => {
        if (!next) {
            setReason('');
            setError(undefined);
        }

        onOpenChange(next);
    };

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={close}
            onConfirm={() =>
                router.post(
                    bulkDestroy.url(),
                    {
                        ids: chosen.map((row) => row.id),
                        ...(reason.trim() === ''
                            ? {}
                            : { reason: reason.trim() }),
                    },
                    {
                        ...removal.handlers,
                        preserveScroll: true,
                        onSuccess: () => {
                            close(false);
                            onDone();
                        },
                        onError: (errors) =>
                            setError(
                                errors.reason ??
                                    errors.ids ??
                                    Object.values(errors)[0],
                            ),
                    },
                )
            }
            processing={removal.busy}
            confirmDisabled={needsReason && reason.trim() === ''}
            title={`حذف ${summary.count} دراسة؟`}
            description={describeBulkDelete(summary)}
            confirmLabel="حذف"
            destructive
        >
            {needsReason && (
                <ul
                    data-slot="bulk-delete-totals"
                    className="space-y-1 text-sm"
                >
                    {summary.totals.map((total) => (
                        <li key={total.currency}>
                            مبالغ تعود إلى الموازنة:{' '}
                            <LtrText>{total.amount}</LtrText> {total.currency}
                        </li>
                    ))}
                </ul>
            )}
            {needsReason && (
                <div className="space-y-2">
                    <Label htmlFor="bulk-delete-reason">سبب الحذف</Label>
                    <Textarea
                        id="bulk-delete-reason"
                        value={reason}
                        maxLength={REASON_MAX}
                        required
                        onChange={(event) => setReason(event.target.value)}
                    />
                </div>
            )}
            <InputError message={error} className="whitespace-pre-line" />
        </ConfirmDialog>
    );
}
