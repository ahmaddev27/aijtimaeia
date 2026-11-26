import { FormField, FormGrid, FormSection } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type { Option } from '@/lib/case-study';
import { FIELD_LIMITS } from '@/lib/field-limits';

export type StudyFields = {
    task_title: string;
    family_size: string;
    housing_type: string;
    housing_condition: string;
    rent_amount: string;
    rent_currency: string;
    case_description: string;
    amount: string;
    currency: string;
};

type Props = {
    values: StudyFields;
    errors: Record<string, string | undefined>;
    housingTypes: Option[];
    currencies: Option[];
    onChange: (key: keyof StudyFields, value: string) => void;
};

const RENTED = 'rented';

function OptionSelect({
    id,
    value,
    options,
    onChange,
}: {
    id: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger id={id} className="min-h-11 w-full">
                <SelectValue placeholder="— اختر —" />
            </SelectTrigger>
            <SelectContent>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** Task, family and housing, the case description, and the amount with its currency (FR-CS-04). */
export function CreateStudySection({
    values,
    errors,
    housingTypes,
    currencies,
    onChange,
}: Props) {
    const rented = values.housing_type === RENTED;

    return (
        <div className="grid gap-6">
            <FormSection title="الأسرة والسكن">
                <FormGrid>
                    <FormField
                        label="المهمة"
                        htmlFor="task-title"
                        error={errors.task_title}
                        hint="تُعبَّأ من أدوار الشخص ويمكن تعديلها."
                    >
                        <Input
                            id="task-title"
                            maxLength={FIELD_LIMITS.taskTitle}
                            value={values.task_title}
                            onChange={(event) => onChange('task_title', event.target.value)}
                        />
                    </FormField>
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
                            onValueChange={(value) => onChange('family_size', value)}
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
                            value={values.housing_type}
                            options={housingTypes}
                            onChange={(value) => onChange('housing_type', value)}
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
                                onChange('housing_condition', event.target.value)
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
                                    onValueChange={(value) => onChange('rent_amount', value)}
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
                                    value={values.rent_currency}
                                    options={currencies}
                                    onChange={(value) => onChange('rent_currency', value)}
                                />
                            </FormField>
                        </>
                    )}
                </FormGrid>
            </FormSection>

            <FormSection title="وصف الحالة">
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
            </FormSection>

            <FormSection title="المبلغ والعملة">
                <FormGrid>
                    <FormField
                        label="المبلغ"
                        htmlFor="amount"
                        error={errors.amount}
                        required
                    >
                        <NumericInput
                            id="amount"
                            decimal
                            className="min-h-11"
                            value={values.amount}
                            onValueChange={(value) => onChange('amount', value)}
                        />
                    </FormField>
                    <FormField
                        label="العملة"
                        htmlFor="currency"
                        error={errors.currency}
                        required
                    >
                        <OptionSelect
                            id="currency"
                            value={values.currency}
                            options={currencies}
                            onChange={(value) => onChange('currency', value)}
                        />
                    </FormField>
                </FormGrid>
            </FormSection>
        </div>
    );
}
