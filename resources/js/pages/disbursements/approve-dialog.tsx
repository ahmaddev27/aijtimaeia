import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { approve } from '@/routes/disbursements';
import { LiveBudgetWarning } from './budget-warning';
import type { CardBudget } from './budget-warning';

type Props = {
    studyId: number;
    outgoingNumber: string;
    /** What the study already holds (an older study), or empty strings. */
    amount: string | null;
    currency: string | null;
    currencies: ComboboxOption[];
    /** What is left of the governorate's budget, for the live warning; null when the viewer is not shown it. */
    budget?: CardBudget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

type Errors = Record<string, string | undefined>;

/** Cuts the trailing zeros MySQL adds to a decimal: «150.00» becomes «150». */
function plainAmount(amount: string | null): string {
    if (!amount) {
        return '';
    }

    return amount.includes('.') ? amount.replace(/\.?0+$/, '') : amount;
}

function missingFields(amount: string, currency: string): Errors {
    return {
        amount: amount.trim() === '' ? 'المبلغ مطلوب.' : undefined,
        currency: currency === '' ? 'العملة مطلوبة.' : undefined,
    };
}

function ApproveForm({
    studyId,
    outgoingNumber,
    amount: storedAmount,
    currency: storedCurrency,
    currencies,
    budget,
    open,
    onOpenChange,
}: Props) {
    const [amount, setAmount] = useState(plainAmount(storedAmount));
    const [currency, setCurrency] = useState(storedCurrency ?? '');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const missing = missingFields(amount, currency);

        if (missing.amount || missing.currency) {
            setErrors(missing);

            return;
        }

        router.post(
            approve.url(studyId),
            { amount, currency },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onError: (serverErrors) => setErrors(serverErrors),
                onSuccess: () => onOpenChange(false),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(next) => !processing && onOpenChange(next)}
            onSubmit={submit}
            title="تأكيد الصرف"
            description={`سيتم تسجيل الدراسة ${outgoingNumber} على أنها «تم الصرف». اكتب المبلغ المصروف وعملته.`}
            submitLabel="تأكيد الصرف"
            submitIcon={actionIcons.disburse}
            processing={processing}
        >
            <FormField
                label="المبلغ"
                htmlFor="disburse-amount"
                error={errors.amount ?? errors.status}
                required
            >
                <NumericInput
                    id="disburse-amount"
                    decimal
                    className="min-h-11"
                    value={amount}
                    onValueChange={setAmount}
                />
            </FormField>
            <FormField
                label="العملة"
                htmlFor="disburse-currency"
                error={errors.currency}
                required
            >
                <OptionSelect
                    id="disburse-currency"
                    label="العملة"
                    value={currency}
                    options={currencies}
                    onValueChange={setCurrency}
                    emptyLabel={null}
                    aria-invalid={!!errors.currency}
                />
            </FormField>
            <LiveBudgetWarning
                budget={budget}
                amount={amount}
                currency={currency}
            />
        </FormDialog>
    );
}

/**
 * «تم الصرف»: the amount and its currency are entered here and saved with the status change. The form is mounted
 * keyed by the opening, so every opening starts from what the study holds now (a revert clears it) while the
 * content stays mounted through the exit animation.
 */
export function ApproveDialog(props: Props) {
    const exit = useDialogExit(props.open ? true : null);

    return <ApproveForm key={exit.session} {...props} />;
}
