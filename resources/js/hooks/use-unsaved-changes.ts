import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { useConfirm } from '@/hooks/use-confirm';
import { markFormDirty } from '@/hooks/use-dirty-forms';
import { actionIcons } from '@/lib/action-icons';
import {
    shouldWarnBeforeLeaving,
    UNSAVED_CHANGES_MESSAGE,
} from '@/lib/request-errors';

let skipNextGuard = false;

/** For a forced move (the session expired): the next visit goes through without the "leave?" prompt. */
export function leaveWithoutWarning(visit: () => void): void {
    skipNextGuard = true;

    try {
        visit();
    } finally {
        skipNextGuard = false;
    }
}

/** Bookkeeping Inertia adds to a pending visit; handing it back in would make the new visit look already finished. */
const INTERNAL_VISIT_FIELDS = [
    'url',
    'cancelToken',
    'completed',
    'cancelled',
    'interrupted',
    'onPrefetchResponse',
    'onPrefetchError',
    'deferredProps',
] as const;

type VisitOptions = NonNullable<Parameters<typeof router.visit>[1]>;

function reissuableOptions(visit: object): VisitOptions {
    const options: Record<string, unknown> = { ...visit };

    for (const field of INTERNAL_VISIT_FIELDS) {
        delete options[field];
    }

    return options as VisitOptions;
}

const LEAVE_PROMPT = {
    title: 'تعديلات غير محفوظة',
    description: UNSAVED_CHANGES_MESSAGE,
    confirmLabel: 'مغادرة دون حفظ',
    cancelLabel: 'البقاء في الصفحة',
    confirmIcon: actionIcons.back,
    tone: 'warning',
} as const;

/** Asks (in the app's own modal) before an Inertia visit or a tab close throws away what the user typed. */
export function useUnsavedChanges(dirty: boolean): void {
    const confirm = useConfirm();

    useEffect(() => {
        if (!dirty) {
            return;
        }

        let active = true;
        const unmarkDirty = markFormDirty();

        // Inertia's `before` event is synchronous, so the visit is cancelled here and sent again
        // (same URL, method, data and options) once the user chooses to leave.
        const removeVisitGuard = router.on('before', (event) => {
            const { url } = event.detail.visit;

            if (
                skipNextGuard ||
                !shouldWarnBeforeLeaving(
                    dirty,
                    event.detail.visit,
                    window.location.pathname,
                )
            ) {
                return;
            }

            event.preventDefault();
            const options = reissuableOptions(event.detail.visit);

            void confirm(LEAVE_PROMPT).then((leave) => {
                // The answer may arrive after the page was left or the form saved: then there is nothing to resend.
                if (active && leave) {
                    leaveWithoutWarning(() => router.visit(url, options));
                }
            });
        });
        // Closing or reloading the tab cannot show a custom modal (browsers forbid it), so the
        // native prompt is the only protection there.
        const warnOnClose = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };

        window.addEventListener('beforeunload', warnOnClose);

        return () => {
            active = false;
            unmarkDirty();
            removeVisitGuard();
            window.removeEventListener('beforeunload', warnOnClose);
        };
    }, [dirty, confirm]);
}
