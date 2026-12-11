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
import { MIN_CODE_DIGITS } from '@/lib/intake-codes';

type Props = {
    letterhead_url: string | null;
    verify_url: string;
    code_digits: number;
};

const NATIONAL_ID_DIGITS = 9;

/** The check: the national id and the ticket, whose length the server sends. Every failure shows the one message the server sends. */
export default function IntakeStart({
    letterhead_url,
    verify_url,
    code_digits,
}: Props) {
    const form = useForm({ national_id: '', code: '' });

    const [idError, setIdError] = useState<string | null>(null);

    const verification = (form.errors as { verification?: string }).verification;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        // A quick check for typos only: the server stays the one that decides.
        if (form.data.national_id.length !== NATIONAL_ID_DIGITS) {
            setIdError(`رقم الهوية يجب أن يكون ${NATIONAL_ID_DIGITS} أرقام`);

            return;
        }

        setIdError(null);
        form.post(verify_url, { preserveScroll: true });
    };

    return (
        <IntakeLayout letterheadUrl={letterhead_url}>
            <Head title="التحقق من التذكرة" />
            <form onSubmit={submit} className="grid gap-5" noValidate>
                <p className="text-center text-sm text-muted-foreground">
                    أدخل رقم الهوية ورقم التذكرة للمتابعة.
                </p>
                <ThrottleNotice />
                {verification && (
                    <Alert variant="destructive" role="alert">
                        <AlertDescription>{verification}</AlertDescription>
                    </Alert>
                )}
                <FormField
                    label="رقم الهوية"
                    htmlFor="national-id"
                    hint={`رقم من ${NATIONAL_ID_DIGITS} خانات`}
                    error={idError ?? form.errors.national_id}
                    required
                >
                    <NumericInput
                        id="national-id"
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
                <FormField
                    label="رقم التذكرة"
                    htmlFor="ticket-code"
                    hint={
                        code_digits > MIN_CODE_DIGITS
                            ? `رقم من ${MIN_CODE_DIGITS} إلى ${code_digits} خانات`
                            : `رقم من ${code_digits} خانات`
                    }
                    error={form.errors.code}
                    required
                >
                    <NumericInput
                        id="ticket-code"
                        name="code"
                        className="min-h-12 text-center text-lg tracking-widest"
                        dir="ltr"
                        maxLength={code_digits}
                        value={form.data.code}
                        onValueChange={(value) => form.setData('code', value)}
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
