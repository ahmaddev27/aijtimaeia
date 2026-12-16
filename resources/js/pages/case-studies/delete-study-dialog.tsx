import { router } from '@inertiajs/react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { useBusy } from '@/hooks/use-busy';
import { destroy } from '@/routes/case-studies';

/**
 * The confirmation before a pending study is deleted, one wording for the study page and the list. From the list
 * (`fromList`) the server brings the user back to the same filters and page; from the study page, which no longer
 * exists afterwards, it goes to the list.
 */
export function DeleteStudyDialog({
    studyId,
    open,
    onOpenChange,
    fromList = false,
}: {
    studyId: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    fromList?: boolean;
}) {
    const removal = useBusy();

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            onConfirm={() =>
                router.delete(destroy.url(studyId), {
                    ...removal.handlers,
                    data: fromList ? { return: 'list' } : undefined,
                    preserveScroll: fromList,
                    onSuccess: () => onOpenChange(false),
                    onError: () => onOpenChange(false),
                })
            }
            processing={removal.busy}
            title="حذف دراسة الحالة"
            description="ستُحذف الدراسة ويبقى رقم الصادر محجوزاً ولا يُعاد استخدامه."
            confirmLabel="حذف"
            destructive
        />
    );
}
