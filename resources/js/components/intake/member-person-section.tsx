import { DatePicker } from '@/components/date-picker';
import { FormField, FormGrid, FormSection } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import type { Option } from '@/lib/case-study';
import { FIELD_LIMITS } from '@/lib/field-limits';

export type MemberPersonFields = {
    full_name: string;
    gender: string;
    birth_date: string;
    marital_status: string;
    address: string;
    phone_primary: string;
};

type Props = {
    values: MemberPersonFields;
    errors: Record<string, string | undefined>;
    genders: Option[];
    maritalStatuses: Option[];
    onChange: (key: keyof MemberPersonFields, value: string) => void;
};

/** The member's own details: the form opens with the registry's values, and every one can be edited. */
export function MemberPersonSection({
    values,
    errors,
    genders,
    maritalStatuses,
    onChange,
}: Props) {
    return (
        <FormSection title="بياناتك">
            <FormGrid>
                <FormField
                    label="الاسم"
                    htmlFor="member-full-name"
                    error={errors.full_name}
                    required
                >
                    <Input
                        id="member-full-name"
                        className="min-h-11"
                        maxLength={FIELD_LIMITS.fullName}
                        value={values.full_name}
                        onChange={(event) =>
                            onChange('full_name', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="الجنس"
                    htmlFor="member-gender"
                    error={errors.gender}
                    required
                >
                    <OptionSelect
                        id="member-gender"
                        label="الجنس"
                        value={values.gender}
                        options={genders}
                        emptyLabel={null}
                        onValueChange={(value) => onChange('gender', value)}
                    />
                </FormField>
                <FormField
                    label="تاريخ الميلاد"
                    htmlFor="member-birth-date"
                    error={errors.birth_date}
                >
                    <DatePicker
                        id="member-birth-date"
                        notAfterToday
                        value={values.birth_date}
                        onValueChange={(value) => onChange('birth_date', value)}
                    />
                </FormField>
                <FormField
                    label="الحالة الاجتماعية"
                    htmlFor="member-marital-status"
                    error={errors.marital_status}
                    required
                >
                    <OptionSelect
                        id="member-marital-status"
                        label="الحالة الاجتماعية"
                        value={values.marital_status}
                        options={maritalStatuses}
                        emptyLabel={null}
                        onValueChange={(value) =>
                            onChange('marital_status', value)
                        }
                    />
                </FormField>
                <FormField
                    label="رقم الجوال"
                    htmlFor="member-phone"
                    error={errors.phone_primary}
                >
                    <NumericInput
                        id="member-phone"
                        className="min-h-11 text-start"
                        dir="ltr"
                        maxLength={FIELD_LIMITS.caseStudyPhone}
                        value={values.phone_primary}
                        onValueChange={(value) =>
                            onChange('phone_primary', value)
                        }
                    />
                </FormField>
                <FormField
                    label="العنوان"
                    htmlFor="member-address"
                    error={errors.address}
                >
                    <Input
                        id="member-address"
                        className="min-h-11"
                        maxLength={FIELD_LIMITS.address}
                        value={values.address}
                        onChange={(event) =>
                            onChange('address', event.target.value)
                        }
                    />
                </FormField>
            </FormGrid>
        </FormSection>
    );
}
