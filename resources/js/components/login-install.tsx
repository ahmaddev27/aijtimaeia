import { PwaDialog } from '@/components/pwa-dialog';
import { Button } from '@/components/ui/button';
import { usePwaStatus } from '@/hooks/use-pwa-status';
import { actionIcons } from '@/lib/action-icons';
import {
    availableAction,
    openPwaDialog,
    promptInstall,
} from '@/lib/pwa-status';

/**
 * The login page has no header, so the offer stands under the form. It ignores «لاحقاً»: that hides the reminder
 * inside the system, and this quiet button is the way back to it.
 */
export function LoginInstall() {
    const action = availableAction(usePwaStatus());

    return (
        <>
            {(action === 'install' || action === 'ios') && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 w-full"
                    icon={actionIcons.install}
                    data-test="login-install"
                    onClick={() =>
                        action === 'install'
                            ? void promptInstall()
                            : openPwaDialog('ios')
                    }
                >
                    تثبيت التطبيق على هذا الجهاز
                </Button>
            )}
            <PwaDialog />
        </>
    );
}
