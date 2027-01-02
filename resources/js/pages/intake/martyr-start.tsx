import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form-field';
import { ThrottleNotice } from '@/components/intake/throttle-notice';
import { NumericInput } from '@/components/numeric-input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import IntakeLayout from '@/layouts/intake-layout';
import { actionIcons } from '@/lib/action-icons';

type Props = {
    letterhead_url: string | null;
    verify_url: string;
};

const NATIONAL_ID_DIGITS = 9;

/** The family types the martyr's id alone; every refusal is the one message the server sends. */
export default function MartyrStart({ letterhead_url, verify_url }: Props) {
    const form = useForm({ national_id: '' });
    const [idError, setIdError] = useState<string | null>(null);
    const verification = (form.errors as { verification?: string }).verification;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (form.data.national_id.length !== NATIONAL_ID_DIGITS) {
            setIdError(`رقم الهوية يجب أن يكون ${NATIONAL_ID_DIGITS} أرقام`);

            return;
        }

        setIdError(null);
        form.post(verify_url, { preserveScroll: true });
    };

    return (
        <IntakeLayout letterheadUrl={letterhead_url}>
            <Head title="تحديث بيانات الشهيد" />
            <form onSubmit={submit} className="grid gap-5" noValidate>
                <p className="text-center text-sm text-muted-foreground">
                    أدخلوا رقم هوية الشهيد لتحديث بياناته.
                </p>
                <ThrottleNotice />
                {verification && (
                    <Alert variant="destructive" role="alert">
                        <AlertDescription>{verification}</AlertDescription>
                    </Alert>
                )}
                <FormField
                    label="رقم هوية الشهيد"
                    htmlFor="martyr-national-id"
                    hint={`رقم من ${NATIONAL_ID_DIGITS} خانات`}
                    error={idError ?? form.errors.national_id}
                    required
                >
                    <NumericInput
                        id="martyr-national-id"
                        name="national_id"
                        className="min-h-12 text-center text-lg"
                        dir="ltr"
                        maxLength={NATIONAL_ID_DIGITS}
                        value={form.data.national_id}
                        onValueChange={(value) => {
                            setIdError(null);
                            form.setData('national_id', value);
                        }}
                    />
                </FormField>
                <Button
                    type="submit"
                    size="lg"
                    className="min-h-12 w-full"
                    icon={actionIcons.next}
                    loading={form.processing}
                >
                    متابعة
                </Button>
            </form>
        </IntakeLayout>
    );
}
