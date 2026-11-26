import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { actionIcons } from '@/lib/action-icons';
import { reject, revert } from '@/routes/disbursements';

const MAX_REASON = 500;

export type ReasonAction = 'reject' | 'revert';

const TEXT: Record<
    ReasonAction,
    { title: string; description: string; label: string; submit: string }
> = {
    reject: {
        title: 'رفض الدراسة',
        description: 'اكتب سبب الرفض، وسيظهر على بطاقة الدراسة.',
        label: 'سبب الرفض',
        submit: 'رفض الدراسة',
    },
    revert: {
        title: 'التراجع عن الحالة',
        description:
            'ستعود الدراسة إلى «قيد الانتظار» وتُمسح بيانات الصرف أو الرفض منها، ويُمسح المبلغ والعملة من الدراسة. تبقى القيم القديمة، المبلغ والعملة ضمنها، في سجل التدقيق.',
        label: 'سبب التراجع',
        submit: 'تأكيد التراجع',
    },
};

type Props = {
    studyId: number;
    action: ReasonAction | null;
    onClose: () => void;
};

function ReasonForm({
    studyId,
    action,
    onClose,
    processing,
    onProcessing,
}: Props & {
    action: ReasonAction;
    processing: boolean;
    onProcessing: (processing: boolean) => void;
}) {
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const reasonId = useId();
    const text = TEXT[action];

    const submit = () => {
        const target = action === 'reject' ? reject : revert;

        router.post(
            target.url(studyId),
            { reason },
            {
                preserveScroll: true,
                onStart: () => onProcessing(true),
                onFinish: () => onProcessing(false),
                onError: setErrors,
                onSuccess: onClose,
            },
        );
    };

    return (
        <div className="grid gap-4">
            <FormField
                label={text.label}
                htmlFor={reasonId}
                error={errors.reason ?? errors.status}
                hint={`${reason.length}/${MAX_REASON}`}
                required
            >
                <textarea
                    id={reasonId}
                    value={reason}
                    maxLength={MAX_REASON}
                    rows={4}
                    onChange={(event) => setReason(event.target.value)}
                    className="min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                />
            </FormField>
            <DialogFooter className="gap-2">
                <Button
                    variant="outline"
                    icon={actionIcons.cancel}
                    disabled={processing}
                    onClick={onClose}
                >
                    إلغاء
                </Button>
                <Button
                    variant="destructive"
                    icon={
                        action === 'reject'
                            ? actionIcons.reject
                            : actionIcons.revert
                    }
                    loading={processing}
                    disabled={reason.trim() === ''}
                    onClick={submit}
                >
                    {text.submit}
                </Button>
            </DialogFooter>
        </div>
    );
}

/** One dialog for the two actions that need a reason of at most 500 characters. */
export function ReasonDialog({ studyId, action, onClose }: Props) {
    const exit = useDialogExit(action);
    const shown = exit.value;
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog
            open={exit.open}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent lockWhileBusy={processing}>
                <DialogHeader>
                    <DialogTitle>
                        {shown ? TEXT[shown].title : ''}
                    </DialogTitle>
                    <DialogDescription>
                        {shown ? TEXT[shown].description : ''}
                    </DialogDescription>
                </DialogHeader>
                {shown && (
                    <ReasonForm
                        key={exit.session}
                        studyId={studyId}
                        action={shown}
                        onClose={onClose}
                        processing={processing}
                        onProcessing={setProcessing}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
