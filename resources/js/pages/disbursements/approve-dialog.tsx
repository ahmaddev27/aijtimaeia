import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { actionIcons } from '@/lib/action-icons';
import { approve } from '@/routes/disbursements';

type Props = {
    studyId: number;
    outgoingNumber: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/** Asks for the explicit confirmation the server requires; the button is disabled while the request is in flight. */
export function ApproveDialog({
    studyId,
    outgoingNumber,
    open,
    onOpenChange,
}: Props) {
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        router.post(
            approve.url(studyId),
            { confirm: true },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    onOpenChange(false);
                },
            },
        );
    };

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={(next) => !processing && onOpenChange(next)}
            onConfirm={submit}
            title="تأكيد الصرف"
            description={`سيتم تسجيل الدراسة ${outgoingNumber} على أنها «تم الصرف». هل تريد المتابعة؟`}
            confirmLabel="تأكيد الصرف"
            confirmIcon={actionIcons.disburse}
            processing={processing}
        />
    );
}
