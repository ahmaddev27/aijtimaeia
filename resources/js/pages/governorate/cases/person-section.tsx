import { AppAlert } from '@/components/app-alert';
import { DatePicker } from '@/components/date-picker';
import { FormField, FormGrid, FormSection } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import type { Option } from '@/lib/case-study';
import { FIELD_LIMITS } from '@/lib/field-limits';

export type CasePersonFields = {
    full_name: string;
    gender: string;
    birth_date: string;
    marital_status: string;
    phone_primary: string;
    address: string;
    /** Filled only to correct the id of someone the registry holds. */
    corrected_national_id: string;
};

type Props = {
    values: CasePersonFields;
    errors: Record<string, string | undefined>;
    /** Nobody in the registry holds the id: the person is added with the case. */
    outside: boolean;
    /** The id does not pass the check digit: it is accepted, after a look at the card. */
    uncheckedId: boolean;
    genders: Option[];
    maritalStatuses: Option[];
    onChange: (key: keyof CasePersonFields, value: string) => void;
};

/** The person of the case: added to the governorate when outside the registry, otherwise corrected on the same record. */
export function PersonSection({
    values,
    errors,
    outside,
    uncheckedId,
    genders,
    maritalStatuses,
    onChange,
}: Props) {
    return (
        <FormSection
            title={outside ? 'شخص من خارج الهيكل' : 'بيانات الشخص من الهيكل'}
        >
            <AppAlert tone="info">
                {outside
                    ? 'الهوية غير موجودة في الهيكل. اكتب بيانات الشخص مرة واحدة، وعند حفظ الحالة يُضاف إلى هيكل محافظتك باسم «حالة اجتماعية».'
                    : 'أي تعديل هنا يُحفظ على بيانات الشخص في الهيكل. الخانة الفارغة لا تمسح القيمة المحفوظة.'}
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
                {!outside && (
                    <FormField
                        label="رقم الهوية الصحيح"
                        htmlFor="case-corrected-id"
                        error={errors.corrected_national_id}
                        hint="اكتبه فقط إذا كان رقم الهوية المسجَّل خطأ."
                    >
                        <NumericInput
                            id="case-corrected-id"
                            maxLength={9}
                            value={values.corrected_national_id}
                            onValueChange={(value) =>
                                onChange('corrected_national_id', value)
                            }
                        />
                    </FormField>
                )}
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
