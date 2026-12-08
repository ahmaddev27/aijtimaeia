import { FormField, FormGrid, FormSection } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { FIELD_LIMITS } from '@/lib/field-limits';
import { cn } from '@/lib/utils';
import type { CaseFields, Option } from './types';

type Props = {
    values: CaseFields;
    errors: Record<string, string | undefined>;
    housingTypes: Option[];
    currencies: Option[];
    onChange: (key: keyof CaseFields, value: string) => void;
    className?: string;
};

/** Family, housing, the case description and the requested amount of an external case. */
export function CaseSection({
    values,
    errors,
    housingTypes,
    currencies,
    onChange,
    className,
}: Props) {
    const rented = values.housing_type === 'rented';

    return (
        <div className={cn('grid items-start gap-6', className)}>
            <FormSection title="الأسرة والسكن">
                <FormGrid>
                    <FormField
                        label="عدد أفراد الأسرة"
                        htmlFor="family-size"
                        error={errors.family_size}
                        hint="من 1 إلى 99."
                        required
                    >
                        <NumericInput
                            id="family-size"
                            className="min-h-11"
                            maxLength={2}
                            value={values.family_size}
                            onValueChange={(value) =>
                                onChange('family_size', value)
                            }
                        />
                    </FormField>
                    <FormField
                        label="نوع السكن"
                        htmlFor="housing-type"
                        error={errors.housing_type}
                        required
                    >
                        <OptionSelect
                            id="housing-type"
                            label="نوع السكن"
                            value={values.housing_type}
                            options={housingTypes}
                            emptyLabel={null}
                            onValueChange={(value) =>
                                onChange('housing_type', value)
                            }
                        />
                    </FormField>
                    <FormField
                        label="حالة السكن"
                        htmlFor="housing-condition"
                        error={errors.housing_condition}
                    >
                        <Input
                            id="housing-condition"
                            maxLength={FIELD_LIMITS.housingCondition}
                            value={values.housing_condition}
                            onChange={(event) =>
                                onChange(
                                    'housing_condition',
                                    event.target.value,
                                )
                            }
                        />
                    </FormField>
                    {rented && (
                        <>
                            <FormField
                                label="قيمة الإيجار"
                                htmlFor="rent-amount"
                                error={errors.rent_amount}
                                required
                            >
                                <NumericInput
                                    id="rent-amount"
                                    decimal
                                    className="min-h-11"
                                    value={values.rent_amount}
                                    onValueChange={(value) =>
                                        onChange('rent_amount', value)
                                    }
                                />
                            </FormField>
                            <FormField
                                label="عملة الإيجار"
                                htmlFor="rent-currency"
                                error={errors.rent_currency}
                                required
                            >
                                <OptionSelect
                                    id="rent-currency"
                                    label="عملة الإيجار"
                                    value={values.rent_currency}
                                    options={currencies}
                                    emptyLabel={null}
                                    onValueChange={(value) =>
                                        onChange('rent_currency', value)
                                    }
                                />
                            </FormField>
                        </>
                    )}
                </FormGrid>
            </FormSection>

            <FormSection title="وصف الحالة والمبلغ">
                <FormField
                    label="وصف الحالة"
                    htmlFor="case-description"
                    error={errors.case_description}
                    required
                >
                    <Textarea
                        id="case-description"
                        maxLength={FIELD_LIMITS.caseDescription}
                        rows={6}
                        value={values.case_description}
                        onChange={(event) =>
                            onChange('case_description', event.target.value)
                        }
                    />
                </FormField>
                <FormGrid>
                    <FormField
                        label="المبلغ"
                        htmlFor="case-amount"
                        error={errors.amount}
                        required
                    >
                        <NumericInput
                            id="case-amount"
                            decimal
                            className="min-h-11"
                            value={values.amount}
                            onValueChange={(value) => onChange('amount', value)}
                        />
                    </FormField>
                    <FormField
                        label="العملة"
                        htmlFor="case-currency"
                        error={errors.currency}
                        required
                    >
                        <OptionSelect
                            id="case-currency"
                            label="العملة"
                            value={values.currency}
                            options={currencies}
                            emptyLabel={null}
                            onValueChange={(value) =>
                                onChange('currency', value)
                            }
                        />
                    </FormField>
                </FormGrid>
            </FormSection>
        </div>
    );
}

/** Changing the housing type away from «rented» clears the rent, as the case study form does. */
export function applyCaseChange<T extends CaseFields>(
    data: T,
    key: keyof CaseFields,
    value: string,
): T {
    return {
        ...data,
        [key]: value,
        ...(key === 'housing_type' && value !== 'rented'
            ? { rent_amount: '', rent_currency: '' }
            : {}),
    };
}
