import type { LucideIcon } from 'lucide-react';
import { createContext, useContext } from 'react';
import type { ConfirmTone } from '@/components/confirm-dialog';

export type ConfirmOptions = {
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    confirmIcon?: LucideIcon;
    tone?: ConfirmTone;
    /** The word the user must type before confirming. */
    requireText?: string;
};

export type ConfirmFn = (options: ConfirmOptions) => Promise<boolean>;

export const ConfirmContext = createContext<ConfirmFn | null>(null);

/** Opens the app's one confirmation modal and resolves `true` (confirmed) or `false` (stayed / dismissed). */
export function useConfirm(): ConfirmFn {
    const confirm = useContext(ConfirmContext);

    if (confirm === null) {
        throw new Error('useConfirm needs a <ConfirmProvider> above it.');
    }

    return confirm;
}
