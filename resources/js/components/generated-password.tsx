import { AppAlert } from '@/components/app-alert';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { actionIcons } from '@/lib/action-icons';

type Props = {
    password: string;
    /** Shown above the password when the account was just created, so both can be handed over together. */
    username?: string | null;
};

/** The one-time temporary password: copyable, and it says it will not appear again. */
export function GeneratedPassword({ password, username }: Props) {
    const [, copy] = useClipboard();

    return (
        <AppAlert tone="warning" title="كلمة المرور المؤقتة">
            {username && (
                <p className="mt-2">
                    اسم المستخدم: <LtrText>{username}</LtrText>
                </p>
            )}
            <div className="mt-2 flex flex-wrap items-center gap-3">
                <code
                    dir="ltr"
                    className="rounded bg-background px-2 py-1 text-base"
                >
                    {password}
                </code>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    icon={actionIcons.copy}
                    onClick={() => copy(password)}
                >
                    نسخ
                </Button>
                <span>تظهر مرة واحدة فقط.</span>
            </div>
        </AppAlert>
    );
}
