import { useId } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Textarea } from '@/components/ui/textarea';
import { useInertiaDialogForm } from '@/hooks/use-inertia-dialog-form';
import { actionIcons } from '@/lib/action-icons';
import { reject } from '@/routes/governorate/member-requests';

export const REASON_MAX = 500;

type Props = {
    requestId: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/** The reason is required: the committee and the member both read it later. */
export function RejectDialog({ requestId, open, onOpenChange }: Props) {
    const uid = useId();
    const { form, submit, close } = useInertiaDialogForm({ reason: '' }, () =>
        onOpenChange(false),
    );

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => (next ? onOpenChange(true) : close())}
            title="رفض الطلب"
            description="اكتب سبب الرفض. الرفض نهائي: لا يستطيع العضو التقديم عبر الرابط مرة أخرى."
            submitLabel="رفض الطلب"
            submitIcon={actionIcons.reject}
            processing={form.processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit('post', reject.url(requestId));
            }}
        >
            <FormField
                label="سبب الرفض"
                htmlFor={`${uid}-reason`}
                error={form.errors.reason}
                hint={`${form.data.reason.length} / ${REASON_MAX}`}
                required
            >
                <Textarea
                    id={`${uid}-reason`}
                    rows={4}
                    maxLength={REASON_MAX}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                />
            </FormField>
        </FormDialog>
    );
}
