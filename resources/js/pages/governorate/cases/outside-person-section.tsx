import { AppAlert } from '@/components/app-alert';
import { DatePicker } from '@/components/date-picker';
import { FormField, FormGrid, FormSection } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import type { Option } from '@/lib/case-study';
import { FIELD_LIMITS } from '@/lib/field-limits';

export type OutsidePersonFields = {
    full_name: string;
    gender: string;
    birth_date: string;
    marital_status: string;
    phone_primary: string;
    address: string;
};

type Props = {
    values: OutsidePersonFields;
    errors: Record<string, string | undefined>;
    /** The id does not pass the check digit: it is accepted, after a look at the card. */
    uncheckedId: boolean;
    genders: Option[];
    maritalStatuses: Option[];
    onChange: (key: keyof OutsidePersonFields, value: string) => void;
};

/** The data of someone the registry does not hold: typed here and added to the governorate with the case. */
export function OutsidePersonSection({
    values,
    errors,
    uncheckedId,
    genders,
    maritalStatuses,
    onChange,
}: Props) {
    return (
        <FormSection title="بيانات شخص من خارج الهيكل">
            <AppAlert tone="info">
                الهوية غير موجودة في الهيكل. اكتب بيانات الشخص، وعند حفظ الحالة
                يُضاف إلى هيكل محافظتك.
            </AppAlert>
            {uncheckedId && (
                <AppAlert tone="warning">
                    رقم الهوية لا يجتاز فحص الأرقام. قارنه ببطاقة الهوية قبل
                    الحفظ.
                </AppAlert>
            )}
            <FormGrid>
                <FormField
                    label="الاسم"
                    htmlFor="case-full-name"
                    error={errors.full_name}
                    required
                >
                    <Input
                        id="case-full-name"
                        maxLength={FIELD_LIMITS.fullName}
                        value={values.full_name}
                        onChange={(event) =>
                            onChange('full_name', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="الجنس"
                    htmlFor="case-gender"
                    error={errors.gender}
                    required
                >
                    <OptionSelect
                        id="case-gender"
                        label="الجنس"
                        value={values.gender}
                        options={genders}
                        emptyLabel={null}
                        onValueChange={(value) => onChange('gender', value)}
                    />
                </FormField>
                <FormField
                    label="الحالة الاجتماعية"
                    htmlFor="case-marital-status"
                    error={errors.marital_status}
                    required
                >
                    <OptionSelect
                        id="case-marital-status"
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
                    label="تاريخ الميلاد"
                    htmlFor="case-birth-date"
                    error={errors.birth_date}
                >
                    <DatePicker
                        id="case-birth-date"
                        notAfterToday
                        value={values.birth_date}
                        onValueChange={(value) => onChange('birth_date', value)}
                    />
                </FormField>
                <FormField
                    label="رقم الجوال"
                    htmlFor="case-phone"
                    error={errors.phone_primary}
                >
                    <NumericInput
                        id="case-phone"
                        maxLength={FIELD_LIMITS.caseStudyPhone}
                        dir="ltr"
                        className="text-start"
                        value={values.phone_primary}
                        onValueChange={(value) =>
                            onChange('phone_primary', value)
                        }
                    />
                </FormField>
                <FormField
                    label="العنوان"
                    htmlFor="case-address"
                    error={errors.address}
                >
                    <Input
                        id="case-address"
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
