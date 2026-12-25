import { useState } from 'react';
import { PwaDialog } from '@/components/pwa-dialog';
import { Button } from '@/components/ui/button';
import { usePwaNotice } from '@/hooks/use-pwa-notice';
import { usePwaStatus } from '@/hooks/use-pwa-status';
import { actionIcons } from '@/lib/action-icons';
import { openPwaDialog, widgetState } from '@/lib/pwa-status';

const INSTALL_LABELS = {
    install: 'تثبيت التطبيق متاح',
    ios: 'إضافة التطبيق إلى الشاشة الرئيسية',
};

const DOT =
    'absolute end-1.5 top-1.5 size-2 rounded-full bg-primary ring-2 ring-background';

function UpdateTrigger({ quiet }: { quiet: boolean }) {
    return (
        <Button
            type="button"
            variant="secondary"
            icon={actionIcons.update}
            className="relative size-11 px-0 has-[>svg]:px-0 md:h-9 md:w-auto md:has-[>svg]:px-3"
            aria-label="تحديث متوفر"
            data-test="pwa-trigger"
            onClick={() => openPwaDialog('update')}
        >
            <span className="hidden md:inline">تحديث متوفر</span>
            {!quiet && (
                <span aria-hidden="true" className={`${DOT} md:hidden`} />
            )}
        </Button>
    );
}

function InstallTrigger({ action }: { action: 'install' | 'ios' }) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            icon={actionIcons.install}
            className="relative size-11 md:size-9"
            aria-label={INSTALL_LABELS[action]}
            data-test="pwa-trigger"
            onClick={() => openPwaDialog(action)}
        >
            <span aria-hidden="true" className={DOT} />
        </Button>
    );
}

/** The header's install / update control, its dialog and its one-off notice. */
export function PwaWidget() {
    const status = usePwaStatus();
    const [now] = useState(() => Date.now());
    const action = widgetState(status, now);

    usePwaNotice();

    return (
        <>
            {action === 'update' && (
                <UpdateTrigger quiet={status.updateDismissed} />
            )}
            {(action === 'install' || action === 'ios') && (
                <InstallTrigger action={action} />
            )}
            <PwaDialog />
        </>
    );
}
