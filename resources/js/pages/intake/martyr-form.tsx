import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormField, RequiredNote } from '@/components/form-field';
import { ThrottleNotice } from '@/components/intake/throttle-notice';
import {
    cleanForSubmit,
    EMPTY_MARTYR,
    missingCount,
} from '@/components/martyrs/form-values';
import { MartyrFields } from '@/components/martyrs/martyr-fields';
import type {
    MartyrFormApi,
    MartyrFormValues,
    MartyrOptions,
} from '@/components/martyrs/types';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { toast } from '@/hooks/use-toast';
import IntakeLayout from '@/layouts/intake-layout';
import { actionIcons } from '@/lib/action-icons';

type Props = {
    letterhead_url: string | null;
    national_id: string;
    prefill: Partial<MartyrFormValues>;
    submit_url: string;
    options: MartyrOptions;
};

const ONCE_NOTICE =
    'يمكن إرسال التحديث مرة واحدة فقط. راجعوا البيانات قبل الإرسال.';
const INCOMPLETE_MESSAGE =
    'لم يُرسل التحديث. أكملوا الحقول المطلوبة ثم أعيدوا الإرسال.';

function Identity({ nationalId }: { nationalId: string }) {
    return (
        <FormField label="رقم هوية الشهيد" htmlFor="martyr-national_id">
            <Input
                id="martyr-national_id"
                className="min-h-11 bg-muted text-start"
                dir="ltr"
                readOnly
                value={nationalId}
            />
        </FormField>
    );
}

/** What the family reads before filling: one time only, and how much is still empty. */
function Intro({ missing }: { missing: number }) {
    return (
        <div className="grid gap-3 text-sm">
            <Alert>
                <AlertDescription className="font-medium">
                    {ONCE_NOTICE}
                </AlertDescription>
            </Alert>
            {missing > 0 && (
                <p role="status" className="text-center">
                    حقول ناقصة: <bdi dir="ltr">{missing}</bdi>
                </p>
            )}
            <RequiredNote className="text-center" />
        </div>
    );
}

/** The stored record, editable: the family fills what is missing and sends it for review, once. */
export default function MartyrUpdateForm({
    letterhead_url,
    national_id,
    prefill,
    submit_url,
    options,
}: Props) {
    const form = useForm<MartyrFormValues>({ ...EMPTY_MARTYR, ...prefill });
    const [confirming, setConfirming] = useState(false);
    const change: MartyrFormApi['change'] = (key, value) =>
        form.setData((current) => ({ ...current, [key]: value }));

    const ask = (event: FormEvent) => {
        event.preventDefault();
        setConfirming(true);
    };

    const send = () => {
        setConfirming(false);
        form.transform(cleanForSubmit);
        form.post(submit_url, {
            preserveScroll: true,
            onError: () => toast.error(INCOMPLETE_MESSAGE),
        });
    };

    return (
        <IntakeLayout letterheadUrl={letterhead_url}>
            <Head title="بيانات الشهيد" />
            <form onSubmit={ask} className="grid gap-6" noValidate>
                <Intro missing={missingCount(form.data)} />
                <ThrottleNotice />
                <MartyrFields
                    api={{
                        values: form.data,
                        errors: form.errors,
                        options,
                        staff: false,
                        change,
                    }}
                    identity={<Identity nationalId={national_id} />}
                />
                <Button
                    type="submit"
                    size="lg"
                    className="min-h-12 w-full"
                    icon={actionIcons.confirm}
                    loading={form.processing}
                >
                    إرسال التحديث
                </Button>
            </form>
            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                onConfirm={send}
                tone="warning"
                title="إرسال التحديث؟"
                description={ONCE_NOTICE}
                confirmLabel="تأكيد الإرسال"
                cancelLabel="رجوع للمراجعة"
            />
        </IntakeLayout>
    );
}
