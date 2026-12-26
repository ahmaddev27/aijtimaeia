import { useEffect } from 'react';
import { usePwaStatus } from '@/hooks/use-pwa-status';
import { toast } from '@/hooks/use-toast';
import { actionIcons } from '@/lib/action-icons';
import {
    getPwaSnapshot,
    markAnnounced,
    openPwaDialog,
    pendingNotice,
} from '@/lib/pwa-status';
import type { PwaAction } from '@/lib/pwa-status';

export const PWA_NOTICE_DURATION_MS = 12_000;

const INSTALL_NOTICE = {
    message: 'ثبّت النظام على جهازك',
    label: 'تثبيت',
    icon: actionIcons.install,
};

const NOTICES = {
    update: {
        message: 'يتوفر تحديث جديد',
        label: 'تحديث',
        icon: actionIcons.update,
    },
    install: INSTALL_NOTICE,
    ios: INSTALL_NOTICE,
};

/** Module level: the header remounts on every page, the notice on screen stays the same one. */
let noticeId: number | null = null;

function announce(action: PwaAction): void {
    const { message, label, icon } = NOTICES[action];

    markAnnounced(action);
    noticeId = toast.notice(message, {
        duration: PWA_NOTICE_DURATION_MS,
        action: { label, icon, onSelect: () => openPwaDialog(action) },
    });
}

/** Announces a state once, and takes the notice away when the dialog it points to is open. */
export function usePwaNotice(): void {
    const status = usePwaStatus();

    useEffect(() => {
        // Read the store again: an effect run twice must not announce twice.
        const current = getPwaSnapshot();

        if (current.dialog !== null) {
            if (noticeId !== null) {
                toast.dismiss(noticeId);
                noticeId = null;
            }

            return;
        }

        const action = pendingNotice(current, Date.now());

        if (action) {
            announce(action);
        }
    }, [status]);
}
