import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useBusy } from '@/hooks/use-busy';
import { destroy } from '@/routes/case-studies';

/** The longest reason the server accepts (CaseStudyDeletionService::REASON_MAX). */
export const REASON_MAX = 500;

export type DeletedStudy = {
    id: number;
    status: string;
    amount: string | null;
    currency_label: string | null;
};

const PENDING_NOTE =
    'ستُحذف الدراسة ويبقى رقم الصادر محجوزاً ولا يُعاد استخدامه.';

/** What a disbursed study's delete does, said plainly: the money goes back to the budget it came from, and the letter goes. */
export function describeDelete(study: DeletedStudy): string {
    if (study.status !== 'disbursed') {
        return PENDING_NOTE;
    }

    const paid = `${study.amount ?? ''} ${study.currency_label ?? ''}`.trim();

    return `ستُحذف الدراسة التي تم صرفها، وسيعود مبلغها (${paid}) إلى الموازنة التي صُرف منها في شهر الصرف نفسه، وتُحذف معها مراسلتها إن وُجدت. يبقى رقم الصادر محجوزاً ولا يُعاد استخدامه.`;
}

/**
 * The confirmation before a study is deleted, one wording for the study page and the list. From the list
 * (`fromList`) the server brings the user back to the same filters and page; from the study page, which no longer
 * exists afterwards, it goes to the list. A disbursed study asks for the reason as well.
 */
export function DeleteStudyDialog({
    study,
    open,
    onOpenChange,
    fromList = false,
}: {
    study: DeletedStudy;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    fromList?: boolean;
}) {
    const removal = useBusy();
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | undefined>();
    const disbursed = study.status === 'disbursed';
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
                router.delete(destroy.url(study.id), {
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

                        // Someone disbursed the study while this dialog was open: reload so it asks for the reason.
                        if (errors.reason && !disbursed) {
                            router.reload();
                        }
                    },
                })
            }
            processing={removal.busy}
            confirmDisabled={disbursed && reason.trim() === ''}
            title="حذف دراسة الحالة"
            description={describeDelete(study)}
            confirmLabel="حذف"
            destructive
        >
            {disbursed && (
                <div className="space-y-2">
                    <Label htmlFor="delete-reason">سبب الحذف</Label>
                    <Textarea
                        id="delete-reason"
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
