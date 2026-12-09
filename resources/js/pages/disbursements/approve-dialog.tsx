import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { LtrText } from '@/components/ltr-text';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { toOptions } from '@/lib/select-value';
import { approve } from '@/routes/disbursements';
import { approve as approveExternal } from '@/routes/external-disbursements';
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
    /** The record's governorate: the first «البند» option. Without it the select is hidden. */
    governorate?: string | null;
    /** A humanitarian case: its amount and currency are fixed, only the «البند» is chosen. */
    section?: 'structure' | 'external';
    /** The case's amount with its currency, shown read-only in the external mode. */
    summary?: string;
    /** The study page (#280) asks to stay on its own page after the approval. */
    returnTo?: 'study';
    /** Called once the approval is saved (the study page then asks for the letter's reason). */
    onApproved?: () => void;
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

/** The «البند» the disbursement is charged to: the governorate (empty value) or one of the funds. */
function BudgetLineField({
    governorate,
    budget,
    value,
    onChange,
    error,
}: {
    governorate: string | null | undefined;
    budget: CardBudget | null | undefined;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const funds = budget?.funds ?? [];

    if (!governorate && funds.length === 0) {
        return null;
    }

    return (
        <FormField label="البند" htmlFor="disburse-fund" error={error}>
            <OptionSelect
                id="disburse-fund"
                label="البند"
                value={value}
                options={toOptions(funds)}
                onValueChange={onChange}
                emptyLabel={governorate ?? 'بدون بند'}
            />
            {!governorate && value === '' && (
                <p role="note" className="mt-1 text-sm text-muted-foreground">
                    لا توجد محافظة لهذا السجل، فلن يُحسب المبلغ على أي بند إلا
                    إذا اخترت صندوقاً.
                </p>
            )}
        </FormField>
    );
}

function ApproveForm({
    studyId,
    outgoingNumber,
    amount: storedAmount,
    currency: storedCurrency,
    currencies,
    budget,
    governorate,
    section = 'structure',
    summary,
    returnTo,
    onApproved,
    open,
    onOpenChange,
}: Props) {
    const external = section === 'external';
    const [amount, setAmount] = useState(plainAmount(storedAmount));
    const [currency, setCurrency] = useState(storedCurrency ?? '');
    const [fundId, setFundId] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const missing = missingFields(amount, currency);

        if (!external && (missing.amount || missing.currency)) {
            setErrors(missing);

            return;
        }

        const budgetFundId = fundId === '' ? null : Number(fundId);

        router.post(
            external ? approveExternal.url(studyId) : approve.url(studyId),
            external
                ? { budget_fund_id: budgetFundId }
                : {
                      amount,
                      currency,
                      budget_fund_id: budgetFundId,
                      ...(returnTo ? { from: returnTo } : {}),
                  },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onError: (serverErrors) => setErrors(serverErrors),
                onSuccess: () => {
                    onOpenChange(false);
                    onApproved?.();
                },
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
            description={
                external
                    ? `سيتم تسجيل الحالة ${outgoingNumber} على أنها «تم الصرف» بمبلغ ${summary ?? ''}. اختر البند.`
                    : `سيتم تسجيل الدراسة ${outgoingNumber} على أنها «تم الصرف». اكتب المبلغ المصروف وعملته.`
            }
            submitLabel="تأكيد الصرف"
            submitIcon={actionIcons.disburse}
            processing={processing}
        >
            {external ? (
                <p className="text-lg font-bold">
                    المبلغ: <LtrText>{summary ?? '—'}</LtrText>
                </p>
            ) : (
                <>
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
                </>
            )}
            <BudgetLineField
                governorate={governorate}
                budget={budget}
                value={fundId}
                onChange={setFundId}
                error={errors.budget_fund_id}
            />
            <LiveBudgetWarning
                budget={budget}
                amount={amount}
                currency={currency}
                fundId={fundId}
            />
        </FormDialog>
    );
}

/**
 * «تم الصرف»: the amount and its currency (read-only for a humanitarian case) and the «البند» are chosen here and saved with the status change. The form is mounted
 * keyed by the opening, so every opening starts from what the study holds now (a revert clears it) while the
 * content stays mounted through the exit animation.
 */
export function ApproveDialog(props: Props) {
    const exit = useDialogExit(props.open ? true : null);

    return <ApproveForm key={exit.session} {...props} />;
}
