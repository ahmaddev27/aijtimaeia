import { router } from '@inertiajs/react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { useBusy } from '@/hooks/use-busy';
import { destroy } from '@/routes/external-cases';

/**
 * The confirmation before a humanitarian case is deleted, one wording for the case page and the list. From the list
 * (`fromList`) the server brings the user back to the same filters and page; from the case page, which no longer
 * exists afterwards, it goes to the list.
 */
export function DeleteCaseDialog({
    caseId,
    open,
    onOpenChange,
    fromList = false,
}: {
    caseId: number;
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
                router.delete(destroy.url(caseId), {
                    ...removal.handlers,
                    data: fromList ? { return: 'list' } : undefined,
                    preserveScroll: fromList,
                    onSuccess: () => onOpenChange(false),
                    onError: () => onOpenChange(false),
                })
            }
            processing={removal.busy}
            title="حذف الحالة"
            description="ستُحذف الحالة ويبقى رقم الصادر محجوزاً ولا يُعاد استخدامه."
            confirmLabel="حذف"
            destructive
        />
    );
}
