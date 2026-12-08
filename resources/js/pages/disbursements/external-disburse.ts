import { router } from '@inertiajs/react';
import { useCallback } from 'react';
import { useConfirm } from '@/hooks/use-confirm';
import { actionIcons } from '@/lib/action-icons';
import { approve } from '@/routes/external-disbursements';

/**
 * «تم الصرف» for a humanitarian case: one confirmation in the app's own modal, then the post. The case already holds
 * its amount and currency from the request, so nothing is typed here; `summary` is what the confirmation repeats.
 */
export function useExternalDisburse(
    caseId: number,
    outgoingNumber: string,
    summary: string,
): () => void {
    const confirm = useConfirm();

    return useCallback(() => {
        void confirm({
            title: 'تأكيد الصرف',
            description: `سيتم تسجيل الحالة ${outgoingNumber} على أنها «تم الصرف» بمبلغ ${summary}.`,
            confirmLabel: 'تأكيد الصرف',
            confirmIcon: actionIcons.disburse,
        }).then((accepted) => {
            if (accepted) {
                router.post(approve.url(caseId), {}, { preserveScroll: true });
            }
        });
    }, [confirm, caseId, outgoingNumber, summary]);
}
