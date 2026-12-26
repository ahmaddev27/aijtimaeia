import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { usePwaStatus } from '@/hooks/use-pwa-status';
import { actionIcons } from '@/lib/action-icons';
import { availableAction, openPwaDialog } from '@/lib/pwa-status';

/** The account menu's quiet way back to the install or update card. */
export function InstallAppButton() {
    const action = availableAction(usePwaStatus());

    if (!action) {
        return null;
    }

    const isUpdate = action === 'update';
    const Icon = isUpdate ? actionIcons.update : actionIcons.install;

    return (
        <>
            <DropdownMenuItem
                className="cursor-pointer"
                onSelect={() => openPwaDialog(action)}
            >
                <Icon className="me-2" />
                {isUpdate ? 'تحديث التطبيق' : 'تثبيت التطبيق'}
            </DropdownMenuItem>
            <DropdownMenuSeparator />
        </>
    );
}
