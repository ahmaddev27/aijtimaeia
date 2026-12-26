import { Button } from '@/components/ui/button';
import { useHasDirtyForm } from '@/hooks/use-dirty-forms';
import { actionIcons } from '@/lib/action-icons';
import {
    acknowledgeIosHint,
    applyUpdate,
    dismissUpdate,
    promptInstall,
    snoozeInstall,
} from '@/lib/pwa-status';
import type { PwaAction } from '@/lib/pwa-status';

/** The words and buttons of each card, shared by the dialog and the settings section. */
export const PWA_CARDS = {
    update: {
        title: 'تحديث جديد متوفر',
        ordered: false,
        lines: ['نسخة أحدث من النظام جاهزة. احفظ عملك ثم حدّث.'],
        primary: {
            label: 'تحديث الآن',
            icon: actionIcons.update,
            run: applyUpdate,
        },
        secondary: {
            label: 'لاحقاً',
            icon: actionIcons.cancel,
            run: dismissUpdate,
        },
    },
    install: {
        title: 'تثبيت التطبيق',
        ordered: false,
        lines: ['ثبّت النظام على جهازك ليفتح كتطبيق مستقل.'],
        primary: {
            label: 'تثبيت',
            icon: actionIcons.install,
            run: () => void promptInstall(),
        },
        secondary: {
            label: 'لاحقاً',
            icon: actionIcons.cancel,
            run: snoozeInstall,
        },
    },
    ios: {
        title: 'إضافة إلى الشاشة الرئيسية',
        ordered: true,
        lines: [
            'اضغط زر المشاركة في المتصفح.',
            'اختر «إضافة إلى الشاشة الرئيسية».',
        ],
        primary: {
            label: 'فهمت',
            icon: actionIcons.confirm,
            run: acknowledgeIosHint,
        },
        secondary: null,
    },
};

function CardLines({ action }: { action: PwaAction }) {
    const { ordered, lines } = PWA_CARDS[action];

    if (ordered) {
        return (
            <ol className="list-inside list-decimal space-y-1">
                {lines.map((line) => (
                    <li key={line}>{line}</li>
                ))}
            </ol>
        );
    }

    return lines.map((line) => <p key={line}>{line}</p>);
}

/** The card's text; a warning joins it when reloading now would drop typed input. */
export function PwaCardText({ action }: { action: PwaAction }) {
    const dirty = useHasDirtyForm();

    return (
        <div className="grid gap-1 text-start text-sm text-muted-foreground">
            <CardLines action={action} />
            {action === 'update' && dirty && (
                <p className="font-medium text-amber-700 dark:text-amber-400">
                    في هذه الصفحة تعديلات لم تُحفظ بعد.
                </p>
            )}
        </div>
    );
}

export function PwaPrimaryButton({ action }: { action: PwaAction }) {
    const { label, icon, run } = PWA_CARDS[action].primary;

    return (
        <Button type="button" icon={icon} onClick={run}>
            {label}
        </Button>
    );
}
