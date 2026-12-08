import { DatePicker } from '@/components/date-picker';
import { FormField, FormGrid } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import { FIELD_LIMITS } from '@/lib/field-limits';
import { fromSelectId, toOptions, toSelectValue } from '@/lib/select-value';
import type {
    GovernorateScope,
    NamedItem,
    Option,
    PersonData,
} from './types';

type Props = {
    values: PersonData;
    errors: Record<string, string | undefined>;
    governorates: NamedItem[];
    scope: GovernorateScope;
    genders: Option[];
    maritalStatuses: Option[];
    onChange: <K extends keyof PersonData>(
        key: K,
        value: PersonData[K],
    ) => void;
};

/** The person's fields; the governorate is forced and locked for a user scoped to one governorate. */
export function PersonSection({
    values,
    errors,
    governorates,
    scope,
    genders,
    maritalStatuses,
    onChange,
}: Props) {
    return (
        <FormGrid>
            <FormField
                label="الاسم"
                htmlFor="person-full-name"
                error={errors['person.full_name']}
                required
            >
                <Input
                    id="person-full-name"
                    maxLength={FIELD_LIMITS.fullName}
                    value={values.full_name}
                    onChange={(event) =>
                        onChange('full_name', event.target.value)
                    }
                />
            </FormField>
            <FormField
                label="الجنس"
                htmlFor="person-gender"
                error={errors['person.gender']}
                required
            >
                <OptionSelect
                    id="person-gender"
                    label="الجنس"
                    value={values.gender}
                    options={genders}
                    emptyLabel={null}
                    onValueChange={(value) => onChange('gender', value)}
                />
            </FormField>
            <FormField
                label="تاريخ الميلاد"
                htmlFor="person-birth-date"
                error={errors['person.birth_date']}
            >
                <DatePicker
                    id="person-birth-date"
                    notAfterToday
                    value={values.birth_date}
                    onValueChange={(value) => onChange('birth_date', value)}
                />
            </FormField>
            <FormField
                label="الحالة الاجتماعية"
                htmlFor="person-marital-status"
                error={errors['person.marital_status']}
                required
            >
                <OptionSelect
                    id="person-marital-status"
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
                htmlFor="person-phone"
                error={errors['person.phone']}
            >
                <NumericInput
                    id="person-phone"
                    maxLength={FIELD_LIMITS.caseStudyPhone}
                    dir="ltr"
                    className="text-start"
                    value={values.phone}
                    onValueChange={(value) => onChange('phone', value)}
                />
            </FormField>
            <FormField
                label="المحافظة"
                htmlFor="person-governorate"
                error={errors['person.governorate_id']}
                required
            >
                <OptionSelect
                    id="person-governorate"
                    label="المحافظة"
                    value={toSelectValue(values.governorate_id)}
                    options={toOptions(governorates)}
                    disabled={!scope.all}
                    onValueChange={(value) =>
                        onChange('governorate_id', fromSelectId(value))
                    }
                />
            </FormField>
            <FormField
                label="العنوان"
                htmlFor="person-address"
                error={errors['person.address']}
            >
                <Input
                    id="person-address"
                    maxLength={FIELD_LIMITS.address}
                    value={values.address}
                    onChange={(event) =>
                        onChange('address', event.target.value)
                    }
                />
            </FormField>
        </FormGrid>
    );
}
