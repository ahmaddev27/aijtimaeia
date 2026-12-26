import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import type { ComboboxOption } from '@/lib/combobox';
import { lineOptions } from './budget-line';
import type { CardBudget } from './budget-warning';

export type Errors = Record<string, string | undefined>;

/** Cuts the trailing zeros MySQL adds to a decimal: «150.00» becomes «150». */
export function plainAmount(amount: string | null): string {
    if (!amount) {
        return '';
    }

    return amount.includes('.') ? amount.replace(/\.?0+$/, '') : amount;
}

export function missingFields(amount: string, currency: string): Errors {
    return {
        amount: amount.trim() === '' ? 'المبلغ مطلوب.' : undefined,
        currency: currency === '' ? 'العملة مطلوبة.' : undefined,
    };
}

/** The amount and its currency, as the approval and the «صرف جديد» dialogs ask for them. */
export function AmountCurrencyFields({
    amount,
    currency,
    currencies,
    errors,
    onAmountChange,
    onCurrencyChange,
}: {
    amount: string;
    currency: string;
    currencies: ComboboxOption[];
    errors: Errors;
    onAmountChange: (value: string) => void;
    onCurrencyChange: (value: string) => void;
}) {
    return (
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
                    onValueChange={onAmountChange}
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
                    onValueChange={onCurrencyChange}
                    emptyLabel={null}
                    aria-invalid={!!errors.currency}
                />
            </FormField>
        </>
    );
}

/** The «البند» the disbursement is charged to: the record's own governorate (empty value), another active governorate (`g3`) or a fund (`f1`). */
export function BudgetLineField({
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
    const options = lineOptions(budget);

    if (!governorate && options.length === 0) {
        return null;
    }

    return (
        <FormField label="البند" htmlFor="disburse-fund" error={error}>
            <OptionSelect
                id="disburse-fund"
                label="البند"
                value={value}
                options={options}
                onValueChange={onChange}
                emptyLabel={governorate ?? 'بدون بند'}
                aria-invalid={!!error}
            />
            {!governorate && value === '' && (
                <p role="note" className="mt-1 text-sm text-muted-foreground">
                    لا توجد محافظة لهذا السجل، فلن يُحسب المبلغ على أي بند إلا
                    إذا اخترت بنداً.
                </p>
            )}
        </FormField>
    );
}
