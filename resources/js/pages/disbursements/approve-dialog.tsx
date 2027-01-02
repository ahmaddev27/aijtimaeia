import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { DatePicker } from '@/components/date-picker';
import { FormDialog } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { LtrText } from '@/components/ltr-text';
import { useDialogExit } from '@/hooks/use-dialog-exit';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import { todayIso } from '@/lib/date-input';
import { approve } from '@/routes/disbursements';
import { approve as approveExternal } from '@/routes/external-disbursements';
import { lineFields } from './budget-line';
import { LiveBudgetWarning } from './budget-warning';
import type { CardBudget } from './budget-warning';
import {
    AmountCurrencyFields,
    BudgetLineField,
    missingFields,
    plainAmount,
} from './disbursement-fields';
import type { Errors } from './disbursement-fields';

/** What the governorate proposed in its letter (#373); never an approved amount. */
export type ProposedAmount = {
    amount: string;
    currency: string;
    currency_label: string;
};

type Props = {
    studyId: number;
    outgoingNumber: string;
    /** What the study already holds (an older study), or empty strings. */
    amount: string | null;
    currency: string | null;
    /** The proposal opens the form when the study holds no amount yet, and stays shown beside whatever is typed. */
    proposed?: ProposedAmount | null;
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

/** The governorate's figure, kept in view whatever amount the committee types. */
function ProposedLine({ proposed }: { proposed: ProposedAmount }) {
    return (
        <p role="note" className="text-sm text-muted-foreground">
            المبلغ المقترح من المحافظة:{' '}
            <LtrText>{plainAmount(proposed.amount)}</LtrText>{' '}
            {proposed.currency_label}
        </p>
    );
}

function ApproveForm({
    studyId,
    outgoingNumber,
    amount: storedAmount,
    currency: storedCurrency,
    proposed,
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
    const prefill = storedAmount ? null : (proposed ?? null);
    const [amount, setAmount] = useState(
        plainAmount(storedAmount ?? prefill?.amount ?? null),
    );
    const [currency, setCurrency] = useState(
        storedCurrency ?? prefill?.currency ?? '',
    );
    const [line, setLine] = useState('');
    const [day, setDay] = useState(todayIso);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const missing = missingFields(amount, currency);

        if (!external && (missing.amount || missing.currency)) {
            setErrors(missing);

            return;
        }

        const fields = lineFields(line);
        // The typed text, not the state: a half-typed day is refused by the server, never replaced by an earlier one.
        const typedDay = String(
            new FormData(event.currentTarget).get('disbursed_on') ?? '',
        );

        router.post(
            external ? approveExternal.url(studyId) : approve.url(studyId),
            external
                ? fields
                : {
                      amount,
                      currency,
                      ...fields,
                      disbursed_on: typedDay,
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
                    {proposed && <ProposedLine proposed={proposed} />}
                    <AmountCurrencyFields
                        amount={amount}
                        currency={currency}
                        currencies={currencies}
                        errors={errors}
                        onAmountChange={setAmount}
                        onCurrencyChange={setCurrency}
                    />
                    <FormField
                        label="تاريخ الصرف"
                        htmlFor="disburse-day"
                        error={errors.disbursed_on}
                        hint="يُحتسب المبلغ من موازنة شهر هذا التاريخ."
                    >
                        <DatePicker
                            id="disburse-day"
                            name="disbursed_on"
                            notAfterToday
                            value={day}
                            onValueChange={setDay}
                        />
                    </FormField>
                </>
            )}
            <BudgetLineField
                governorate={governorate}
                budget={budget}
                value={line}
                onChange={setLine}
                error={errors.budget_fund_id ?? errors.budget_governorate_id}
            />
            <LiveBudgetWarning
                budget={budget}
                amount={amount}
                currency={currency}
                line={line}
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
