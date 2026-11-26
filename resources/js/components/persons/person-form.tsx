import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { Combobox } from '@/components/combobox';
import { DateField } from '@/components/date-field';
import {
    FormActions,
    FormField,
    FormGrid,
    FormSection,
} from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UnsavedChangesGuard } from '@/components/unsaved-changes-guard';
import { actionIcons } from '@/lib/action-icons';
import type { Lookups } from '@/lib/persons';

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
    is_verified: boolean;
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

const selectClass =
    'min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm';

const toOptions = (items: { id: number; name: string }[]) =>
    items.map((item) => ({ value: String(item.id), label: item.name }));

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

type Item = { value: string | number; label: string };

function Options({ items }: { items: Item[] }) {
    return (
        <>
            <option value="">— اختر —</option>
            {items.map((item) => (
                <option key={item.value} value={item.value}>
                    {item.label}
                </option>
            ))}
        </>
    );
}

/** The fields shared by adding and editing a person; the server validates and answers in Arabic. */
export function PersonForm({
    action,
    values = {},
    lookups,
    submitLabel,
    cancelHref,
}: Props) {
    const [governorate, setGovernorate] = useState(
        String(values.governorate_id ?? ''),
    );
    const [sector, setSector] = useState(String(values.sector_id ?? ''));
    const [region, setRegion] = useState(String(values.region_id ?? ''));
    const [task, setTask] = useState(String(values.org_task_id ?? ''));
    const sectors = lookups.sectors.filter(
        (s) => String(s.governorate_id) === governorate,
    );
    const regions = lookups.regions.filter(
        (r) => String(r.sector_id) === sector,
    );

    return (
        <Form {...action} className="grid gap-6">
            {({ errors, processing, isDirty }) => (
                <>
                    <UnsavedChangesGuard dirty={isDirty && !processing} />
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
                                    maxLength={190}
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
                                <Input
                                    id="national_id"
                                    name="national_id"
                                    defaultValue={values.national_id ?? ''}
                                    inputMode="numeric"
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
                                <select
                                    id="gender"
                                    name="gender"
                                    defaultValue={values.gender ?? ''}
                                    className={selectClass}
                                >
                                    <Options items={GENDERS} />
                                </select>
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection title="التواصل">
                        <FormGrid>
                            <FormField
                                label="الجوال"
                                htmlFor="phone_primary"
                                error={errors.phone_primary}
                                hint="الصيغة 05XXXXXXXX"
                            >
                                <Input
                                    id="phone_primary"
                                    name="phone_primary"
                                    defaultValue={values.phone_primary ?? ''}
                                    inputMode="numeric"
                                    dir="ltr"
                                    className="min-h-11 text-start tabular-nums"
                                />
                            </FormField>
                            <FormField
                                label="جوال آخر"
                                htmlFor="phone_secondary"
                                error={errors.phone_secondary}
                            >
                                <Input
                                    id="phone_secondary"
                                    name="phone_secondary"
                                    defaultValue={values.phone_secondary ?? ''}
                                    inputMode="numeric"
                                    dir="ltr"
                                    className="min-h-11 text-start tabular-nums"
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection title="الميلاد والحالة الاجتماعية">
                        <FormGrid>
                            <FormField
                                label="تاريخ الميلاد"
                                htmlFor="birth_date"
                                error={errors.birth_date}
                            >
                                <DateField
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
                                <select
                                    id="marital_status"
                                    name="marital_status"
                                    defaultValue={values.marital_status ?? ''}
                                    className={selectClass}
                                >
                                    <Options items={MARITAL} />
                                </select>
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
                                <select
                                    id="governorate_id"
                                    name="governorate_id"
                                    value={governorate}
                                    onChange={(event) => {
                                        setGovernorate(event.target.value);
                                        setSector('');
                                        setRegion('');
                                    }}
                                    className={selectClass}
                                >
                                    <Options
                                        items={lookups.governorates.map(
                                            (g) => ({
                                                value: g.id,
                                                label: g.name,
                                            }),
                                        )}
                                    />
                                </select>
                            </FormField>
                            <FormField
                                label="القاطع"
                                htmlFor="sector_id"
                                error={errors.sector_id}
                            >
                                <select
                                    id="sector_id"
                                    name="sector_id"
                                    value={sector}
                                    onChange={(event) => {
                                        setSector(event.target.value);
                                        setRegion('');
                                    }}
                                    className={selectClass}
                                >
                                    <Options
                                        items={sectors.map((s) => ({
                                            value: s.id,
                                            label: s.name,
                                        }))}
                                    />
                                </select>
                            </FormField>
                            <FormField
                                label="المنطقة"
                                htmlFor="region_id"
                                error={errors.region_id}
                            >
                                <Combobox
                                    id="region_id"
                                    name="region_id"
                                    value={region}
                                    onValueChange={setRegion}
                                    options={toOptions(regions)}
                                    className="min-h-11"
                                />
                            </FormField>
                            <FormField
                                label="المهمة التنظيمية"
                                htmlFor="org_task_id"
                                error={errors.org_task_id}
                            >
                                <Combobox
                                    id="org_task_id"
                                    name="org_task_id"
                                    value={task}
                                    onValueChange={setTask}
                                    options={toOptions(lookups.orgTasks)}
                                    className="min-h-11"
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection title="العنوان">
                        <FormField
                            label="العنوان"
                            htmlFor="address"
                            error={errors.address}
                        >
                            <Input
                                id="address"
                                name="address"
                                defaultValue={values.address ?? ''}
                                maxLength={255}
                                className="min-h-11"
                            />
                        </FormField>
                    </FormSection>

                    <FormActions sticky>
                        <Button
                            className="min-h-11"
                            icon={actionIcons.save}
                            loading={processing}
                        >
                            {submitLabel}
                        </Button>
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
                    </FormActions>
                </>
            )}
        </Form>
    );
}
