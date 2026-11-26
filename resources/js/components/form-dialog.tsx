import type { LucideIcon } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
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

type Size = 'sm' | 'md' | 'lg';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    submitLabel?: string;
    submitIcon?: LucideIcon;
    cancelLabel?: string;
    processing?: boolean;
    submitDisabled?: boolean;
    onSubmit: (event: FormEvent<HTMLFormElement>) => void;
    children: ReactNode;
    size?: Size;
};

const SIZE_CLASS: Record<Size, string> = {
    sm: 'sm:max-w-sm',
    md: 'sm:max-w-lg',
    lg: 'sm:max-w-2xl',
};

/** On small screens the sheet hugs the bottom edge so the keyboard never hides the footer. */
const MOBILE_CLASS =
    'max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-b-none';

export function FormDialog({
    open,
    onOpenChange,
    title,
    description,
    submitLabel = 'حفظ',
    submitIcon = actionIcons.save,
    cancelLabel = 'إلغاء',
    processing = false,
    submitDisabled = false,
    onSubmit,
    children,
    size = 'md',
}: Props) {
    const lockWhileBusy = (event: Event) => {
        if (processing) {
            event.preventDefault();
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={cn(SIZE_CLASS[size], MOBILE_CLASS)}
                lockWhileBusy={processing}
                onEscapeKeyDown={lockWhileBusy}
                onInteractOutside={lockWhileBusy}
            >
                <form onSubmit={onSubmit} className="grid gap-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription
                            className={description ? undefined : 'sr-only'}
                        >
                            {description ?? title}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid max-h-[calc(100dvh-12rem)] gap-4 overflow-y-auto px-1">
                        {children}
                    </div>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            icon={actionIcons.cancel}
                            disabled={processing}
                            onClick={() => onOpenChange(false)}
                        >
                            {cancelLabel}
                        </Button>
                        <Button
                            type="submit"
                            icon={submitIcon}
                            loading={processing}
                            disabled={submitDisabled}
                        >
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
