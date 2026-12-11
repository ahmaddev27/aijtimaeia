import { Link, usePage } from '@inertiajs/react';
import { edit } from '@/routes/admin/letter-settings';

export const RECIPIENT_UNSET_MESSAGE =
    'لا يمكن إرسال مراسلة قبل تحديد المرسل إليه في إعدادات الكتاب.';

const SETTINGS_PERMISSION = 'settings.manage';

/** Why the correspondence buttons are off, and (only for someone who may open them) the way to the letter settings. */
export function RecipientHint({ className }: { className?: string }) {
    const { auth } = usePage().props;
    const canOpenSettings = auth.permissions.includes(SETTINGS_PERMISSION);

    return (
        <p
            role="note"
            data-slot="recipient-hint"
            className={className ?? 'w-full text-sm text-muted-foreground'}
        >
            {RECIPIENT_UNSET_MESSAGE}
            {canOpenSettings && (
                <>
                    {' '}
                    <Link href={edit()} className="underline">
                        فتح إعدادات الكتاب
                    </Link>
                </>
            )}
        </p>
    );
}
