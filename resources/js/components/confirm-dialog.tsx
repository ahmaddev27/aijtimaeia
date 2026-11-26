import type { LucideIcon } from 'lucide-react';
import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { actionIcons } from '@/lib/action-icons';
import { cn } from '@/lib/utils';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onConfirm: () => void;
    title: string;
    description?: string;
    confirmLabel?: string;
    /** Defaults to the trash icon for a destructive dialog and a check mark otherwise. */
    confirmIcon?: LucideIcon;
    cancelLabel?: string;
    destructive?: boolean;
    processing?: boolean;
};

export function ConfirmDialog({
    open,
    onOpenChange,
    onConfirm,
    title,
    description,
    confirmLabel = 'تأكيد',
    confirmIcon,
    cancelLabel = 'إلغاء',
    destructive = false,
    processing = false,
}: Props) {
    const cancelRef = useRef<HTMLButtonElement>(null);
    const lockWhileBusy = (event: Event) => {
        if (processing) {
            event.preventDefault();
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                role="alertdialog"
                lockWhileBusy={processing}
                className={cn(
                    'max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-b-none',
                    destructive && '[&>button]:hidden',
                )}
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onEscapeKeyDown={lockWhileBusy}
                onInteractOutside={lockWhileBusy}
            >
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {description ?? title}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2">
                    <Button
                        ref={cancelRef}
                        type="button"
                        variant="outline"
                        icon={actionIcons.cancel}
                        disabled={processing}
                        onClick={() => onOpenChange(false)}
                    >
                        {cancelLabel}
                    </Button>
                    <Button
                        type="button"
                        variant={destructive ? 'destructive' : 'default'}
                        icon={
                            confirmIcon ??
                            (destructive
                                ? actionIcons.delete
                                : actionIcons.confirm)
                        }
                        loading={processing}
                        onClick={onConfirm}
                    >
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
