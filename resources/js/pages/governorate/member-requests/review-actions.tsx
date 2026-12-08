import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/hooks/use-confirm';
import { actionIcons } from '@/lib/action-icons';
import { approve } from '@/routes/governorate/member-requests';
import { RejectDialog } from './reject-dialog';

/** Approve (after a confirmation) and reject (with a reason) of a request that is still open. */
export function ReviewActions({ requestId }: { requestId: number }) {
    const confirm = useConfirm();
    const [rejecting, setRejecting] = useState(false);
    const form = useForm({});

    const onApprove = async () => {
        const confirmed = await confirm({
            title: 'قبول الطلب؟',
            description:
                'يصبح الطلب مقبولاً ويمكن إضافته إلى كتاب يُرسل للجنة.',
            confirmLabel: 'قبول',
            confirmIcon: actionIcons.confirm,
        });

        if (confirmed) {
            form.post(approve.url(requestId), { preserveScroll: true });
        }
    };

    return (
        <>
            <Button
                type="button"
                className="min-h-11"
                icon={actionIcons.confirm}
                loading={form.processing}
                onClick={onApprove}
            >
                قبول
            </Button>
            <Button
                type="button"
                variant="soft-destructive"
                className="min-h-11"
                icon={actionIcons.reject}
                disabled={form.processing}
                onClick={() => setRejecting(true)}
            >
                رفض
            </Button>
            <RejectDialog
                requestId={requestId}
                open={rejecting}
                onOpenChange={setRejecting}
            />
        </>
    );
}
