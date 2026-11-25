import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
};

const selectClass =
    'min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm';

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
            <option value="">بدون</option>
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
}: Props) {
    const [governorate, setGovernorate] = useState(
        String(values.governorate_id ?? ''),
    );
    const [sector, setSector] = useState(String(values.sector_id ?? ''));
    const sectors = lookups.sectors.filter(
        (s) => String(s.governorate_id) === governorate,
    );
    const regions = lookups.regions.filter((r) => String(r.sector_id) === sector);

    return (
        <Form {...action} className="space-y-5">
            {({ errors, processing }) => (
                <>
                    <FormField
                        label="الاسم الكامل"
                        htmlFor="full_name"
                        error={errors.full_name}
                        required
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
                            className="min-h-11 text-start"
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
                    <FormField
                        label="تاريخ الميلاد"
                        htmlFor="birth_date"
                        error={errors.birth_date}
                    >
                        <Input
                            id="birth_date"
                            name="birth_date"
                            type="date"
                            defaultValue={values.birth_date ?? ''}
                            dir="ltr"
                            className="min-h-11 text-start"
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
                            className="min-h-11 text-start"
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
                            className="min-h-11 text-start"
                        />
                    </FormField>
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
                            }}
                            className={selectClass}
                        >
                            <Options
                                items={lookups.governorates.map((g) => ({
                                    value: g.id,
                                    label: g.name,
                                }))}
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
                            onChange={(event) => setSector(event.target.value)}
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
                        <select
                            id="region_id"
                            name="region_id"
                            key={sector}
                            defaultValue={values.region_id ?? ''}
                            className={selectClass}
                        >
                            <Options
                                items={regions.map((r) => ({
                                    value: r.id,
                                    label: r.name,
                                }))}
                            />
                        </select>
                    </FormField>
                    <FormField
                        label="المهمة التنظيمية"
                        htmlFor="org_task_id"
                        error={errors.org_task_id}
                    >
                        <select
                            id="org_task_id"
                            name="org_task_id"
                            defaultValue={values.org_task_id ?? ''}
                            className={selectClass}
                        >
                            <Options
                                items={lookups.orgTasks.map((t) => ({
                                    value: t.id,
                                    label: t.name,
                                }))}
                            />
                        </select>
                    </FormField>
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
                    <Button className="min-h-11" disabled={processing}>
                        {submitLabel}
                    </Button>
                </>
            )}
        </Form>
    );
}
