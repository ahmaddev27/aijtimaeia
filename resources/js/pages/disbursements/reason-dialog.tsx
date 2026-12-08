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
import {
    reject as rejectExternal,
    revert as revertExternal,
} from '@/routes/external-disbursements';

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

/** The humanitarian cases say «حالة» where the structure says «دراسة»; their revert goes back to the batch. */
const EXTERNAL_TEXT: typeof TEXT = {
    reject: {
        title: 'رفض الحالة',
        description: 'اكتب سبب الرفض، وسيظهر على بطاقة الحالة.',
        label: 'سبب الرفض',
        submit: 'رفض الحالة',
    },
    revert: {
        title: 'التراجع عن الحالة',
        description:
            'ستعود الحالة إلى «بالكشف» وتُمسح بيانات الصرف أو الرفض منها. تبقى القيم القديمة في سجل التدقيق.',
        label: 'سبب التراجع',
        submit: 'تأكيد التراجع',
    },
};

type Props = {
    studyId: number;
    /** The section of the card; a humanitarian case posts to its own routes. */
    section?: 'structure' | 'external';
    action: ReasonAction | null;
    onClose: () => void;
};

function ReasonForm({
    studyId,
    section,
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
    const external = section === 'external';
    const text = (external ? EXTERNAL_TEXT : TEXT)[action];

    const submit = () => {
        const target = {
            reject: external ? rejectExternal : reject,
            revert: external ? revertExternal : revert,
        }[action];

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
export function ReasonDialog({ studyId, section, action, onClose }: Props) {
    const exit = useDialogExit(action);
    const shown = exit.value;
    const texts = section === 'external' ? EXTERNAL_TEXT : TEXT;
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog
            open={exit.open}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent lockWhileBusy={processing}>
                <DialogHeader>
                    <DialogTitle>
                        {shown ? texts[shown].title : ''}
                    </DialogTitle>
                    <DialogDescription>
                        {shown ? texts[shown].description : ''}
                    </DialogDescription>
                </DialogHeader>
                {shown && (
                    <ReasonForm
                        key={exit.session}
                        studyId={studyId}
                        section={section}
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
