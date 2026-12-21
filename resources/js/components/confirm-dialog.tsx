import { CircleHelp, OctagonAlert, TriangleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { actionIcons } from '@/lib/action-icons';
import { cn } from '@/lib/utils';

export type ConfirmTone = 'default' | 'warning' | 'destructive';

const toneStyles: Record<ConfirmTone, { icon: LucideIcon; badge: string }> = {
    default: { icon: CircleHelp, badge: 'bg-primary/10 text-primary' },
    warning: {
        icon: TriangleAlert,
        badge: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    },
    destructive: {
        icon: OctagonAlert,
        badge: 'bg-destructive/10 text-destructive',
    },
};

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
    /** Shorthand for `tone="destructive"`. */
    destructive?: boolean;
    /** Picks the header icon and colour; the confirm button is red for `destructive` only. */
    tone?: ConfirmTone;
    processing?: boolean;
    /** A word the user must type exactly before the confirm button works (for irreversible actions). */
    requireText?: string;
    /** Extra content between the description and the buttons, such as a field for a reason. */
    children?: ReactNode;
    /** Keeps the confirm button off, for a field in `children` that is not filled yet. */
    confirmDisabled?: boolean;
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
    tone,
    processing = false,
    requireText,
    children,
    confirmDisabled = false,
}: Props) {
    const resolvedTone = tone ?? (destructive ? 'destructive' : 'default');
    const isDestructive = resolvedTone === 'destructive';
    const ToneIcon = toneStyles[resolvedTone].icon;
    const cancelRef = useRef<HTMLButtonElement>(null);
    const fieldId = useId();
    const [typed, setTyped] = useState('');
    const [wasOpen, setWasOpen] = useState(open);
    const typedOk = requireText === undefined || typed.trim() === requireText;

    // A word typed for one question must never carry over to the next one. Reset while rendering when `open`
    // changes (React's "adjust state when a prop changes"), not in an effect, so no stale word is ever painted.
    if (open !== wasOpen) {
        setWasOpen(open);

        if (!open) {
            setTyped('');
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                role="alertdialog"
                data-sheet
                lockWhileBusy={processing}
                className={cn(
                    'max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-b-none',
                    isDestructive && '[&>button]:hidden',
                )}
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
            >
                <div className="flex items-start gap-3">
                    <span
                        aria-hidden="true"
                        className={cn(
                            'flex size-10 shrink-0 items-center justify-center rounded-full',
                            toneStyles[resolvedTone].badge,
                        )}
                    >
                        <ToneIcon className="size-5" />
                    </span>
                    <DialogHeader className="min-w-0 flex-1">
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>
                            {description ?? title}
                        </DialogDescription>
                    </DialogHeader>
                </div>
                {requireText !== undefined && (
                    <div className="space-y-2">
                        <Label htmlFor={fieldId}>
                            للتأكيد اكتب كلمة «{requireText}»
                        </Label>
                        <Input
                            id={fieldId}
                            value={typed}
                            autoComplete="off"
                            onChange={(event) => setTyped(event.target.value)}
                        />
                    </div>
                )}
                {children}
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
                        variant={isDestructive ? 'destructive' : 'default'}
                        icon={
                            confirmIcon ??
                            (isDestructive
                                ? actionIcons.delete
                                : actionIcons.confirm)
                        }
                        loading={processing}
                        disabled={!typedOk || confirmDisabled}
                        onClick={onConfirm}
                    >
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
