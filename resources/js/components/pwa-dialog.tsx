import { useRef, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import {
    PWA_CARDS,
    PwaCardText,
    PwaPrimaryButton,
} from '@/components/pwa-card';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { usePwaStatus } from '@/hooks/use-pwa-status';
import { closePwaDialog } from '@/lib/pwa-status';
import type { PwaAction } from '@/lib/pwa-status';

/**
 * There is no `DialogTrigger` (the card opens from the header, a menu, a notice or the settings), so the element
 * that had the focus is remembered here and gets it back. A notice or a menu item is gone by then (as is the header
 * trigger after «لاحقاً»), so the trigger and then the page itself stand in for it.
 */
function useReturnFocus() {
    const opener = useRef<HTMLElement | null>(null);

    return {
        remember: () => {
            opener.current = document.activeElement as HTMLElement | null;
        },
        restore: (event: Event) => {
            const opened = opener.current;
            const usable =
                opened?.isConnected && opened !== document.body ? opened : null;
            const target =
                usable ??
                document.querySelector<HTMLElement>(
                    '[data-test="pwa-trigger"]',
                ) ??
                document.getElementById('main');

            event.preventDefault();
            target?.focus({ preventScroll: true });
        },
    };
}

/** The open card: a centred dialog on desktop, a bottom sheet on phones. */
export function PwaDialog() {
    const { dialog } = usePwaStatus();
    const [shown, setShown] = useState<PwaAction>(dialog ?? 'install');
    const quietRef = useRef<HTMLButtonElement>(null);
    const focus = useReturnFocus();

    // Keep the last card on screen while the dialog animates out.
    if (dialog !== null && dialog !== shown) {
        setShown(dialog);
    }

    const { title, secondary } = PWA_CARDS[shown];

    return (
        <Dialog
            open={dialog !== null}
            onOpenChange={(open) => {
                if (!open) {
                    closePwaDialog();
                }
            }}
        >
            <DialogContent
                data-sheet
                className="max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-b-none sm:max-w-md"
                onOpenAutoFocus={(event) => {
                    focus.remember();

                    if (quietRef.current) {
                        event.preventDefault();
                        quietRef.current.focus();
                    }
                }}
                onCloseAutoFocus={focus.restore}
            >
                <div className="flex items-start gap-3 pe-6">
                    <AppLogoIcon sizes="48px" className="size-12 shrink-0" />
                    <DialogHeader className="min-w-0 flex-1 text-start">
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription asChild>
                            <div>
                                <PwaCardText action={shown} />
                            </div>
                        </DialogDescription>
                    </DialogHeader>
                </div>
                <DialogFooter className="gap-2">
                    {secondary && (
                        <Button
                            ref={quietRef}
                            type="button"
                            variant="outline"
                            icon={secondary.icon}
                            onClick={secondary.run}
                        >
                            {secondary.label}
                        </Button>
                    )}
                    <PwaPrimaryButton action={shown} />
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
