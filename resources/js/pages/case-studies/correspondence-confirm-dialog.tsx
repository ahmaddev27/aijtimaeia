import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { actionIcons } from '@/lib/action-icons';
import { store } from '@/routes/correspondences';

type Errors = Record<string, string>;

type Props = {
    studyId: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Called once the letter is made, before the page comes back with its PDF. */
    onCreated?: () => void;
};

function ConfirmForm({ studyId, open, onOpenChange, onCreated }: Props) {
    const [errors, setErrors] = useState<Errors>({});
    const [busy, setBusy] = useState(false);

    const submit = () => {
        router.post(
            store.url(),
            { kind: 'individual', study_ids: [studyId], return: 'back' },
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
            description="تُنشأ مراسلة واحدة بالمبلغ الحالي ويُحجز لها رقم صادر، والسبب من وصف الحالة. بعدها يمكنك طباعتها متى شئت."
            submitLabel="إنشاء وتنزيل"
            submitIcon={actionIcons.downloadPdf}
            processing={busy}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            {errors.study_ids ? (
                <p role="alert" className="text-sm text-destructive">
                    {errors.study_ids}
                </p>
            ) : null}
        </FormDialog>
    );
}

/**
 * The confirmation before an individual letter: it reserves an outgoing number and is made once per study, so it is
 * asked first. The reason is not typed here; the server takes it from the case description. The form is mounted
 * only while the dialog is open, so every opening starts without an old error.
 */
export function CorrespondenceConfirmDialog(props: Props) {
    return props.open ? <ConfirmForm {...props} /> : null;
}
