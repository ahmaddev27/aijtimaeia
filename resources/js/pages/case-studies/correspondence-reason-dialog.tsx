import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Textarea } from '@/components/ui/textarea';
import { actionIcons } from '@/lib/action-icons';
import { store } from '@/routes/correspondences';

export const DEFAULT_REASON = 'ظروف اقتصادية صعبة';
const REASON_MAX = 300;

type Errors = Record<string, string>;

type Props = {
    studyId: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Called once the letter is made, before the page comes back with its PDF. */
    onCreated?: () => void;
};

function ReasonForm({ studyId, open, onOpenChange, onCreated }: Props) {
    const [reason, setReason] = useState(DEFAULT_REASON);
    const [errors, setErrors] = useState<Errors>({});
    const [busy, setBusy] = useState(false);

    const submit = () => {
        router.post(
            store.url(),
            {
                kind: 'individual',
                study_ids: [studyId],
                reason,
                return: 'back',
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: setErrors,
                onSuccess: () => {
                    onOpenChange(false);
                    onCreated?.();
                },
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !busy && onOpenChange(next)}
            title="إرسال مراسلة"
            description="تُنشأ مراسلة فردية بالمبلغ الحالي ويُحجز لها رقم صادر، ثم يُنزَّل ملفها."
            submitLabel="إنشاء وتنزيل"
            submitIcon={actionIcons.downloadPdf}
            processing={busy}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <FormField
                label="السبب"
                htmlFor="correspondence-reason"
                error={errors.reason ?? errors.study_ids}
                hint="يظهر في الكتاب بعد «حيث يعاني من»."
            >
                <Textarea
                    id="correspondence-reason"
                    value={reason}
                    maxLength={REASON_MAX}
                    onChange={(event) => setReason(event.target.value)}
                />
            </FormField>
        </FormDialog>
    );
}

/**
 * The reason of an individual letter, asked once and defaulting to «ظروف اقتصادية صعبة». The form is mounted only
 * while the dialog is open, so every opening starts from the default and no old error.
 */
export function CorrespondenceReasonDialog(props: Props) {
    return props.open ? <ReasonForm {...props} /> : null;
}
