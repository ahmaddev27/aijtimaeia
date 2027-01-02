import { useId } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Textarea } from '@/components/ui/textarea';
import { useInertiaDialogForm } from '@/hooks/use-inertia-dialog-form';
import { actionIcons } from '@/lib/action-icons';
import { reject } from '@/routes/martyrs/updates';

export const NOTE_MAX = 500;

type Props = {
    updateId: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/** Rejecting is final: the family cannot send a second update. */
export function RejectDialog({ updateId, open, onOpenChange }: Props) {
    const uid = useId();
    const { form, submit, close } = useInertiaDialogForm({ note: '' }, () =>
        onOpenChange(false),
    );

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => (next ? onOpenChange(true) : close())}
            title="رفض التحديث"
            description="لا يتغير السجل المحفوظ، ويبقى الرابط مغلقاً. يمكنك تعديل السجل يدوياً عند الحاجة."
            submitLabel="رفض التحديث"
            submitIcon={actionIcons.reject}
            submitDisabled={form.data.note.trim() === ''}
            processing={form.processing}
            onSubmit={(event) => {
                event.preventDefault();
                submit('post', reject.url(updateId));
            }}
        >
            <FormField
                label="سبب الرفض"
                htmlFor={`${uid}-note`}
                error={form.errors.note}
                hint={`${form.data.note.length} / ${NOTE_MAX}`}
                required
            >
                <Textarea
                    id={`${uid}-note`}
                    rows={4}
                    maxLength={NOTE_MAX}
                    value={form.data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                />
            </FormField>
        </FormDialog>
    );
}
