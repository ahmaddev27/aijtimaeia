import { Amount } from '@/components/amount';
import { DatePicker } from '@/components/date-picker';
import { DetailField, DetailGrid } from '@/components/detail-section';
import { FormField, FormGrid, FormSection } from '@/components/form-field';
import type { ComboboxOption } from '@/lib/combobox';
import { formatIsoDate } from '@/lib/date-input';
import { lineFields, lineValueOf } from '../disbursements/budget-line';
import {
    AmountCurrencyFields,
    BudgetLineField,
} from '../disbursements/disbursement-fields';
import type { Errors } from '../disbursements/disbursement-fields';
import type { EditDisbursement, MoneyFields } from './disbursement-money';

const TITLE = 'الصرف';
const HINT =
    'هذا تصحيح للصرف نفسه. لصرف جديد استخدم «صرف جديد» من صفحة الدراسة.';
const NO_PERMISSION =
    'تعديل المبلغ والعملة والبند والتاريخ يحتاج صلاحيتي الصرف والتراجع عن الصرف.';

type Props = {
    disbursement: EditDisbursement;
    values: Partial<MoneyFields>;
    currencies: ComboboxOption[];
    errors: Errors;
    onChange: (money: Partial<MoneyFields>) => void;
};

function ReadOnlyMoney({ disbursement }: { disbursement: EditDisbursement }) {
    return (
        <FormSection title={TITLE}>
            <DetailGrid>
                <DetailField
                    label="المبلغ"
                    value={
                        <Amount amount={disbursement.amount} currency={null} />
                    }
                />
                <DetailField
                    label="العملة"
                    value={disbursement.currency_label}
                />
                <DetailField label="البند" value={disbursement.line} />
                <DetailField
                    label="تاريخ الصرف"
                    value={formatIsoDate(disbursement.disbursed_on)}
                    numeric
                />
            </DetailGrid>
            <p role="note" className="text-sm text-muted-foreground">
                {NO_PERMISSION}
            </p>
        </FormSection>
    );
}

/** «الصرف» of a disbursed study: the payment that was made, corrected here by those who may disburse and revert. */
export function DisbursementSection({
    disbursement,
    values,
    currencies,
    errors,
    onChange,
}: Props) {
    if (!disbursement.can_edit) {
        return <ReadOnlyMoney disbursement={disbursement} />;
    }

    return (
        <FormSection title={TITLE} description={HINT}>
            <FormGrid>
                <AmountCurrencyFields
                    amount={values.amount ?? ''}
                    currency={values.currency ?? ''}
                    currencies={currencies}
                    // Not the whole bag: the amount field would repeat the `status` message.
                    errors={{
                        amount: errors.amount,
                        currency: errors.currency,
                    }}
                    onAmountChange={(amount) => onChange({ amount })}
                    onCurrencyChange={(currency) => onChange({ currency })}
                />
                <BudgetLineField
                    governorate={disbursement.governorate}
                    budget={disbursement.budget}
                    value={lineValueOf(disbursement.budget, values)}
                    onChange={(line) => onChange(lineFields(line))}
                    error={
                        errors.budget_fund_id ?? errors.budget_governorate_id
                    }
                />
                <FormField
                    label="تاريخ الصرف"
                    htmlFor="disbursed-on"
                    error={errors.disbursed_on}
                    required
                >
                    <DatePicker
                        id="disbursed-on"
                        name="disbursed_on"
                        notAfterToday
                        value={values.disbursed_on ?? ''}
                        onValueChange={(disbursed_on) =>
                            onChange({ disbursed_on })
                        }
                    />
                </FormField>
            </FormGrid>
        </FormSection>
    );
}
