import type { ReactNode } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { ConfirmContext } from '@/hooks/use-confirm';
import type { ConfirmFn, ConfirmOptions } from '@/hooks/use-confirm';

/** Mounted once for the whole app: any code can `await confirm({...})` instead of calling `window.confirm`. */
export function ConfirmProvider({ children }: { children: ReactNode }) {
    const [options, setOptions] = useState<ConfirmOptions | null>(null);
    const [open, setOpen] = useState(false);
    const resolver = useRef<((answer: boolean) => void) | null>(null);

    const settle = useCallback((answer: boolean) => {
        resolver.current?.(answer);
        resolver.current = null;
        setOpen(false);
    }, []);

    // An unmounted provider cannot be answered any more, so waiting callers get "no" instead of hanging.
    useEffect(() => () => resolver.current?.(false), []);

    const confirm = useCallback<ConfirmFn>((next) => {
        // A newer question replaces an unanswered one; the old caller is told "no".
        resolver.current?.(false);

        return new Promise<boolean>((resolve) => {
            resolver.current = resolve;
            setOptions(next);
            setOpen(true);
        });
    }, []);

    return (
        <ConfirmContext.Provider value={confirm}>
            {children}
            {options && (
                <ConfirmDialog
                    open={open}
                    onOpenChange={(next) => !next && settle(false)}
                    onConfirm={() => settle(true)}
                    {...options}
                />
            )}
        </ConfirmContext.Provider>
    );
}
