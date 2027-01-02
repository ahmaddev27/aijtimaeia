import type { ReactNode } from 'react';
import { FormGrid, FormSection } from '@/components/form-field';
import {
    DateField,
    DigitsField,
    SelectField,
    TextField,
    YES_NO,
} from './fields';
import { isEmployed, MARTYR_LIMITS } from './form-values';
import type { MartyrFormApi } from './types';

function EmploymentFields({ api }: { api: MartyrFormApi }) {
    return (
        <>
            <TextField
                api={api}
                name="employer"
                label="جهة العمل"
                maxLength={MARTYR_LIMITS.name}
            />
            <TextField
                api={api}
                name="job_title"
                label="طبيعة الوظيفة"
                maxLength={MARTYR_LIMITS.name}
            />
            <DigitsField
                api={api}
                name="salary"
                label="قيمة الراتب الشهري"
                decimal
                maxLength={MARTYR_LIMITS.salary}
            />
            <SelectField
                api={api}
                name="salary_currency"
                label="العملة"
                options={api.options.currencies}
            />
        </>
    );
}

/** `identity` is the national id: read-only for the family, editable for staff. */
export function DeceasedSection({
    api,
    identity,
}: {
    api: MartyrFormApi;
    identity: ReactNode;
}) {
    return (
        <FormSection title="بيانات الشهيد">
            <FormGrid>
                <TextField
                    api={api}
                    name="full_name"
                    label="اسم الشهيد رباعياً"
                    maxLength={MARTYR_LIMITS.name}
                />
                {identity}
                <DateField api={api} name="birth_date" label="تاريخ الميلاد" />
                <DateField
                    api={api}
                    name="martyrdom_date"
                    label="تاريخ الاستشهاد"
                />
                <SelectField
                    api={api}
                    name="gender"
                    label="الجنس"
                    options={api.options.genders}
                />
                <SelectField
                    api={api}
                    name="marital_status"
                    label="الحالة الاجتماعية"
                    options={api.options.marital_statuses}
                />
                <SelectField
                    api={api}
                    name="is_employed"
                    label="هل الشهيد موظف؟"
                    options={YES_NO}
                />
                {isEmployed(api.values) && <EmploymentFields api={api} />}
            </FormGrid>
        </FormSection>
    );
}
