import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { actionIcons } from '@/lib/action-icons';
import { store } from '@/routes/correspondences';

const DEFAULT_REASON = 'ظروف اقتصادية صعبة';
const REASON_MAX = 300;

type Errors = Record<string, string>;

/** «طباعة مراسلة»: asks for the reason of the request, creates the letter and downloads its PDF. */
export function CorrespondenceButton({ studyId }: { studyId: number }) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState(DEFAULT_REASON);
    const [errors, setErrors] = useState<Errors>({});
    const [busy, setBusy] = useState(false);

    const submit = () => {
        router.post(
            store.url(),
            { kind: 'individual', study_ids: [studyId], reason },
            {
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: setErrors,
                onSuccess: () => setOpen(false),
            },
        );
    };

    return (
        <>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.print}
                onClick={() => setOpen(true)}
            >
                طباعة مراسلة
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="طباعة مراسلة"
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
        </>
    );
}
