import { Download } from 'lucide-react';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { usePwaInstall } from '@/hooks/use-pwa-install';

/** Install entry for the account menu: native prompt where supported, a hint on iOS. */
export function InstallAppButton() {
    const { canInstall, showIosHint, install } = usePwaInstall();

    if (!canInstall && !showIosHint) {
        return null;
    }

    return (
        <>
            {canInstall ? (
                <DropdownMenuItem
                    className="cursor-pointer"
                    onSelect={() => void install()}
                >
                    <Download className="me-2" />
                    تثبيت التطبيق
                </DropdownMenuItem>
            ) : (
                <p className="px-2 py-1.5 text-start text-xs text-muted-foreground">
                    لتثبيت التطبيق: اضغط زر المشاركة ثم «إضافة إلى الشاشة
                    الرئيسية».
                </p>
            )}
            <DropdownMenuSeparator />
        </>
    );
}
