import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import {
    shouldWarnBeforeLeaving,
    UNSAVED_CHANGES_MESSAGE,
} from '@/lib/request-errors';

/** Asks before an Inertia visit or a tab close throws away what the user typed. */
export function useUnsavedChanges(dirty: boolean): void {
    useEffect(() => {
        if (!dirty) {
            return;
        }

        const removeVisitGuard = router.on('before', (event) => {
            const leaving = shouldWarnBeforeLeaving(
                dirty,
                event.detail.visit,
                window.location.pathname,
            );

            if (leaving && !window.confirm(UNSAVED_CHANGES_MESSAGE)) {
                event.preventDefault();
            }
        });
        const warnOnClose = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };

        window.addEventListener('beforeunload', warnOnClose);

        return () => {
            removeVisitGuard();
            window.removeEventListener('beforeunload', warnOnClose);
        };
    }, [dirty]);
}
