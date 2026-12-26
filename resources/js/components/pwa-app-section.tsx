import { FormSection } from '@/components/form-field';
import {
    PWA_CARDS,
    PwaCardText,
    PwaPrimaryButton,
} from '@/components/pwa-card';
import { usePwaStatus } from '@/hooks/use-pwa-status';
import { availableAction } from '@/lib/pwa-status';

/** Settings block «التطبيق»: the current status and its action, also after the offer was waved away. */
export function PwaAppSection() {
    const status = usePwaStatus();
    const action = availableAction(status);

    return (
        <FormSection title="التطبيق">
            {status.installed && (
                <p className="text-sm">التطبيق مثبّت على هذا الجهاز.</p>
            )}
            {!status.installed && action === null && (
                <p className="text-sm text-muted-foreground">
                    التثبيت غير متاح من هذا المتصفح حالياً.
                </p>
            )}
            {action && (
                <div className="grid justify-items-start gap-3">
                    <p className="text-sm font-medium">
                        {PWA_CARDS[action].title}
                    </p>
                    <PwaCardText action={action} />
                    {action !== 'ios' && <PwaPrimaryButton action={action} />}
                </div>
            )}
        </FormSection>
    );
}
