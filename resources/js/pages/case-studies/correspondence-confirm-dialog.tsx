import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { actionIcons } from '@/lib/action-icons';
import { store } from '@/routes/correspondences';
import { store as storeExternal } from '@/routes/external-cases/correspondence';

type Errors = Record<string, string>;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Called once the letter is made, before its page opens. */
    onCreated?: () => void;
} & (
    | { studyId: number; externalCaseId?: never }
    | { externalCaseId: number; studyId?: never }
);

/** Where the letter is asked for: a study's goes through the correspondences, a humanitarian case's through the case. */
function request(props: Props): {
    url: string;
    data: Record<string, string | number[]>;
} {
    return props.externalCaseId === undefined
        ? {
              url: store.url(),
              data: { kind: 'individual', study_ids: [props.studyId] },
          }
        : { url: storeExternal.url(props.externalCaseId), data: {} };
}

function ConfirmForm(props: Props) {
    const { open, onOpenChange, onCreated } = props;
    const [errors, setErrors] = useState<Errors>({});
    const [busy, setBusy] = useState(false);

    const submit = () => {
        const { url, data } = request(props);

        router.post(url, data, {
            // A refusal keeps the place; the letter's page starts at its top.
            preserveScroll: 'errors',
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: setErrors,
            onSuccess: () => {
                onOpenChange(false);
                onCreated?.();
            },
        });
    };

    // The study's error sits under `study_ids`, the case's under `external_case`: one message either way.
    const firstError = Object.values(errors)[0];

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !busy && onOpenChange(next)}
            title="إرسال مراسلة"
            description="تُنشأ مراسلة واحدة بالمبلغ الحالي ويُحجز لها رقم صادر، والسبب من وصف الحالة. في الصفحة التالية يمكنك تعديل النص قبل طباعتها."
            submitLabel="إنشاء ومتابعة"
            submitIcon={actionIcons.next}
            processing={busy}
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            {firstError ? (
                <p role="alert" className="text-sm text-destructive">
                    {firstError}
                </p>
            ) : null}
        </FormDialog>
    );
}

/**
 * The confirmation before an individual letter: it reserves an outgoing number and is made once per study, so it is
 * asked first. The reason is not typed here; the server takes it from the case description and the letter's page
 * lets it be changed. The form is mounted only while the dialog is open, so every opening starts without an old error.
 */
export function CorrespondenceConfirmDialog(props: Props) {
    return props.open ? <ConfirmForm {...props} /> : null;
}
