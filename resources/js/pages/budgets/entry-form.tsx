import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DatePicker } from '@/components/date-picker';
import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { actionIcons } from '@/lib/action-icons';
import { store as storeGovernorate } from '@/routes/budgets/entries';
import { store as storeFund } from '@/routes/budgets/funds/entries';
import type { BudgetLine } from './types';

type Props = {
    line: BudgetLine;
    currencies: { value: string; label: string }[];
};

const KINDS = [
    { value: 'extra', label: 'رصيد إضافي' },
    { value: 'correction', label: 'تصحيح (خصم من الرصيد الإضافي)' },
];

const storeUrl = (line: BudgetLine) =>
    line.kind === 'fund'
        ? storeFund.url({ fund: line.id })
        : storeGovernorate.url({ governorate: line.id });

/** The sign of the amount is the kind: the user never types a minus. */
function signed(amount: string, correction: boolean): string {
    return amount !== '' && correction ? `-${amount}` : amount;
}

/** A correction needs its reason, so the note is required for it. */
export function EntryForm({ line, currencies }: Props) {
    const { errors } = usePage().props;
    const [kind, setKind] = useState('extra');
    const [currency, setCurrency] = useState(currencies[0]?.value ?? '');
    const [amount, setAmount] = useState('');
    const [date, setDate] = useState('');
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);
    const correction = kind === 'correction';

    const submit = () => {
        router.post(
            storeUrl(line),
            {
                currency,
                amount: signed(amount, correction),
                entry_date: date,
                note,
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setAmount('');
                    setNote('');
                },
            },
        );
    };

    return (
        <form
            aria-label="إضافة رصيد إضافي"
            className="grid gap-4 rounded-lg border p-4 md:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <FormField label="نوع الحركة" htmlFor="budget-kind" required>
                <OptionSelect
                    id="budget-kind"
                    label="نوع الحركة"
                    value={kind}
                    onValueChange={setKind}
                    options={KINDS}
                    emptyLabel={null}
                />
            </FormField>
            <FormField
                label="العملة"
                htmlFor="budget-currency"
                error={errors.currency}
                required
            >
                <OptionSelect
                    id="budget-currency"
                    label="العملة"
                    value={currency}
                    onValueChange={setCurrency}
                    options={currencies}
                    emptyLabel={null}
                />
            </FormField>
            <FormField
                label="المبلغ"
                htmlFor="budget-amount"
                error={errors.amount}
                required
            >
                <NumericInput
                    id="budget-amount"
                    decimal
                    maxLength={13}
                    value={amount}
                    onValueChange={setAmount}
                />
            </FormField>
            <FormField
                label="تاريخ الحركة"
                htmlFor="budget-date"
                error={errors.entry_date}
                required
            >
                <DatePicker
                    id="budget-date"
                    notAfterToday
                    value={date}
                    onValueChange={setDate}
                />
            </FormField>
            <FormField
                label="الملاحظة"
                htmlFor="budget-note"
                error={errors.note}
                required={correction}
                hint={correction ? 'سبب التصحيح مطلوب.' : undefined}
                wide
            >
                <Textarea
                    id="budget-note"
                    maxLength={500}
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                />
            </FormField>
            <div className="md:col-span-2">
                <Button
                    type="submit"
                    className="min-h-11"
                    icon={actionIcons.save}
                    loading={processing}
                >
                    حفظ الرصيد
                </Button>
            </div>
        </form>
    );
}
