import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DatePicker } from '@/components/date-picker';
import {
    FormActions,
    FormField,
    FormGrid,
    FormSection,
    RequiredNote,
} from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { PersonFlagFields } from '@/components/persons/person-flag-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UnsavedChangesGuard } from '@/components/unsaved-changes-guard';
import { actionIcons } from '@/lib/action-icons';
import { FIELD_LIMITS } from '@/lib/field-limits';
import type { Lookups } from '@/lib/persons';
import { toOptions, toSelectValue } from '@/lib/select-value';

export type PersonFormValues = {
    full_name: string;
    national_id: string | null;
    gender: string | null;
    birth_date: string | null;
    marital_status: string | null;
    address: string | null;
    phone_primary: string | null;
    phone_secondary: string | null;
    governorate_id: number | null;
    sector_id: number | null;
    region_id: number | null;
    org_task_id: number | null;
    is_leadership: boolean;
    in_allowance_list: boolean;
};

type Props = {
    // The Wayfinder form variant of the target route (store or update).
    action: {
        action: string;
        method: 'get' | 'post';
    };
    values?: Partial<PersonFormValues>;
    lookups: Lookups;
    submitLabel: string;
    cancelHref?: string;
};

const GENDERS = [
    { value: 'male', label: 'ذكر' },
    { value: 'female', label: 'أنثى' },
];

const MARITAL = [
    { value: 'married', label: 'متزوج / متزوجة' },
    { value: 'single', label: 'أعزب / عزباء' },
    { value: 'widowed', label: 'أرمل / أرملة' },
    { value: 'divorced', label: 'مطلق / مطلقة' },
];

/** The fields shared by adding and editing a person; the server validates and answers in Arabic. */
export function PersonForm({
    action,
    values = {},
    lookups,
    submitLabel,
    cancelHref,
}: Props) {
    const [gender, setGender] = useState(toSelectValue(values.gender));
    const [marital, setMarital] = useState(
        toSelectValue(values.marital_status),
    );
    const [governorate, setGovernorate] = useState(
        toSelectValue(values.governorate_id),
    );
    const [sector, setSector] = useState(toSelectValue(values.sector_id));
    const [region, setRegion] = useState(toSelectValue(values.region_id));
    const [task, setTask] = useState(toSelectValue(values.org_task_id));
    const sectors = lookups.sectors.filter(
        (s) => String(s.governorate_id) === governorate,
    );
    const regions = lookups.regions.filter(
        (r) => String(r.sector_id) === sector,
    );

    return (
        <Form {...action} className="grid items-start gap-6 xl:grid-cols-2">
            {({ errors, processing, isDirty }) => (
                <>
                    <UnsavedChangesGuard dirty={isDirty && !processing} />
                    <RequiredNote className="xl:col-span-2" />
                    <FormSection title="الاسم والهوية">
                        <FormGrid>
                            <FormField
                                label="الاسم الكامل"
                                htmlFor="full_name"
                                error={errors.full_name}
                                required
                                wide
                            >
                                <Input
                                    id="full_name"
                                    name="full_name"
                                    defaultValue={values.full_name ?? ''}
                                    maxLength={FIELD_LIMITS.fullName}
                                    required
                                    className="min-h-11"
                                />
                            </FormField>
                            <FormField
                                label="رقم الهوية"
                                htmlFor="national_id"
                                error={errors.national_id}
                                hint="تسعة أرقام. اتركه فارغاً إن لم يتوفر."
                            >
                                <NumericInput
                                    id="national_id"
                                    name="national_id"
                                    defaultValue={values.national_id ?? ''}
                                    maxLength={FIELD_LIMITS.nationalId}
                                    dir="ltr"
                                    className="min-h-11 text-start tabular-nums"
                                    autoComplete="off"
                                />
                            </FormField>
                            <FormField
                                label="الجنس"
                                htmlFor="gender"
                                error={errors.gender}
                            >
                                <OptionSelect
                                    id="gender"
                                    name="gender"
                                    label="الجنس"
                                    value={gender}
                                    onValueChange={setGender}
                                    options={GENDERS}
                                    aria-invalid={!!errors.gender}
                                />
                            </FormField>
                            <FormField
                                label="الجوال"
                                htmlFor="phone_primary"
                                error={errors.phone_primary}
                                hint="الصيغة 05XXXXXXXX"
                            >
                                <NumericInput
                                    id="phone_primary"
                                    name="phone_primary"
                                    defaultValue={values.phone_primary ?? ''}
                                    maxLength={FIELD_LIMITS.phone}
                                    dir="ltr"
                                    className="min-h-11 text-start tabular-nums"
                                />
                            </FormField>
                            <FormField
                                label="جوال آخر"
                                htmlFor="phone_secondary"
                                error={errors.phone_secondary}
                            >
                                <NumericInput
                                    id="phone_secondary"
                                    name="phone_secondary"
                                    defaultValue={values.phone_secondary ?? ''}
                                    maxLength={FIELD_LIMITS.phone}
                                    dir="ltr"
                                    className="min-h-11 text-start tabular-nums"
                                />
                            </FormField>
                            <FormField
                                label="تاريخ الميلاد"
                                htmlFor="birth_date"
                                error={errors.birth_date}
                            >
                                <DatePicker
                                    id="birth_date"
                                    name="birth_date"
                                    notAfterToday
                                    defaultValue={values.birth_date}
                                    className="min-h-11"
                                />
                            </FormField>
                            <FormField
                                label="الحالة الاجتماعية"
                                htmlFor="marital_status"
                                error={errors.marital_status}
                            >
                                <OptionSelect
                                    id="marital_status"
                                    name="marital_status"
                                    label="الحالة الاجتماعية"
                                    value={marital}
                                    onValueChange={setMarital}
                                    options={MARITAL}
                                    aria-invalid={!!errors.marital_status}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection
                        title="الهيكل التنظيمي"
                        description="المحافظة ثم القاطع ثم المنطقة ثم المهمة."
                    >
                        <FormGrid>
                            <FormField
                                label="المحافظة"
                                htmlFor="governorate_id"
                                error={errors.governorate_id}
                            >
                                <OptionSelect
                                    id="governorate_id"
                                    name="governorate_id"
                                    label="المحافظة"
                                    value={governorate}
                                    onValueChange={(next) => {
                                        setGovernorate(next);
                                        setSector('');
                                        setRegion('');
                                    }}
                                    options={toOptions(lookups.governorates)}
                                    aria-invalid={!!errors.governorate_id}
                                />
                            </FormField>
                            <FormField
                                label="القاطع"
                                htmlFor="sector_id"
                                error={errors.sector_id}
                            >
                                <OptionSelect
                                    id="sector_id"
                                    name="sector_id"
                                    label="القاطع"
                                    value={sector}
                                    onValueChange={(next) => {
                                        setSector(next);
                                        setRegion('');
                                    }}
                                    options={toOptions(sectors)}
                                    disabled={governorate === ''}
                                    disabledLabel="اختر المحافظة أولاً"
                                    aria-invalid={!!errors.sector_id}
                                />
                            </FormField>
                            <FormField
                                label="المنطقة"
                                htmlFor="region_id"
                                error={errors.region_id}
                            >
                                <OptionSelect
                                    id="region_id"
                                    name="region_id"
                                    label="المنطقة"
                                    value={region}
                                    onValueChange={setRegion}
                                    options={toOptions(regions)}
                                    disabled={sector === ''}
                                    disabledLabel="اختر القاطع أولاً"
                                    searchable
                                    aria-invalid={!!errors.region_id}
                                />
                            </FormField>
                            <FormField
                                label="المهمة التنظيمية"
                                htmlFor="org_task_id"
                                error={errors.org_task_id}
                            >
                                <OptionSelect
                                    id="org_task_id"
                                    name="org_task_id"
                                    label="المهمة التنظيمية"
                                    value={task}
                                    onValueChange={setTask}
                                    options={toOptions(lookups.orgTasks)}
                                    searchable
                                    aria-invalid={!!errors.org_task_id}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection title="العنوان" className="xl:col-span-2">
                        <FormField
                            label="العنوان"
                            htmlFor="address"
                            error={errors.address}
                        >
                            <Input
                                id="address"
                                name="address"
                                defaultValue={values.address ?? ''}
                                maxLength={FIELD_LIMITS.address}
                                className="min-h-11"
                            />
                        </FormField>
                    </FormSection>

                    <PersonFlagFields
                        leadership={values.is_leadership}
                        allowance={values.in_allowance_list}
                    />

                    <FormActions sticky className="xl:col-span-2">
                        {cancelHref && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={cancelHref}>
                                    <ActionIcon name="cancel" />
                                    إلغاء
                                </Link>
                            </Button>
                        )}
                        <Button
                            className="min-h-11"
                            icon={actionIcons.save}
                            loading={processing}
                        >
                            {submitLabel}
                        </Button>
                    </FormActions>
                </>
            )}
        </Form>
    );
}
