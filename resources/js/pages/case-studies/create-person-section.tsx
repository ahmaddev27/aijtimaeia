import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    Lookups,
    NamedItem,
    Option,
    PersonFields,
} from '@/lib/case-study';

const NONE = 'none';

type Props = {
    values: PersonFields;
    errors: Record<string, string | undefined>;
    locked: Set<keyof PersonFields>;
    /** The person is already in the registry: the name is shown, not typed. */
    existing: boolean;
    lookups: Lookups;
    genders: Option[];
    maritalStatuses: Option[];
    onChange: <K extends keyof PersonFields>(
        key: K,
        value: PersonFields[K],
    ) => void;
};

function ListSelect({
    id,
    value,
    items,
    disabled,
    onChange,
}: {
    id: string;
    value: number | null;
    items: NamedItem[];
    disabled: boolean;
    onChange: (value: number | null) => void;
}) {
    return (
        <Select
            value={value === null ? NONE : String(value)}
            disabled={disabled}
            onValueChange={(next) => onChange(next === NONE ? null : Number(next))}
        >
            <SelectTrigger id={id} className="min-h-11 w-full">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>غير محدد</SelectItem>
                {items.map((item) => (
                    <SelectItem key={item.id} value={String(item.id)}>
                        {item.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function OptionSelect({
    id,
    value,
    options,
    disabled,
    onChange,
}: {
    id: string;
    value: string;
    options: Option[];
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <Select value={value} disabled={disabled} onValueChange={onChange}>
            <SelectTrigger id={id} className="min-h-11 w-full">
                <SelectValue placeholder="اختر" />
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

/** The first section of the letter: who the person is. A field with a stored value is locked unless editing is open. */
export function CreatePersonSection({
    values,
    errors,
    locked,
    existing,
    lookups,
    genders,
    maritalStatuses,
    onChange,
}: Props) {
    const sectors = lookups.sectors.filter(
        (item) => item.governorate_id === values.governorate_id,
    );
    const regions = lookups.regions.filter(
        (item) => item.sector_id === values.sector_id,
    );
    const hint = (key: keyof PersonFields) =>
        locked.has(key) ? 'محفوظ سابقاً ولا يمكن تغييره بهذا الزر.' : undefined;

    return (
        <section className="grid gap-4 sm:grid-cols-2">
            <FormField
                label="الاسم"
                htmlFor="person-full-name"
                error={errors['person.full_name']}
                hint={hint('full_name')}
                required
            >
                <Input
                    id="person-full-name"
                    value={values.full_name}
                    disabled={locked.has('full_name') || existing}
                    onChange={(event) => onChange('full_name', event.target.value)}
                />
            </FormField>
            <FormField
                label="الجنس"
                htmlFor="person-gender"
                error={errors['person.gender']}
                hint={hint('gender')}
                required
            >
                <OptionSelect
                    id="person-gender"
                    value={values.gender}
                    options={genders}
                    disabled={locked.has('gender')}
                    onChange={(value) => onChange('gender', value)}
                />
            </FormField>
            <FormField
                label="تاريخ الميلاد"
                htmlFor="person-birth-date"
                error={errors['person.birth_date']}
                hint={hint('birth_date')}
            >
                <Input
                    id="person-birth-date"
                    type="date"
                    value={values.birth_date}
                    disabled={locked.has('birth_date')}
                    onChange={(event) => onChange('birth_date', event.target.value)}
                />
            </FormField>
            <FormField
                label="الحالة الاجتماعية"
                htmlFor="person-marital-status"
                error={errors['person.marital_status']}
                hint={hint('marital_status')}
                required
            >
                <OptionSelect
                    id="person-marital-status"
                    value={values.marital_status}
                    options={maritalStatuses}
                    disabled={locked.has('marital_status')}
                    onChange={(value) => onChange('marital_status', value)}
                />
            </FormField>
            <FormField
                label="رقم الجوال"
                htmlFor="person-phone"
                error={errors['person.phone_primary']}
                hint={hint('phone_primary')}
            >
                <NumericInput
                    id="person-phone"
                    dir="ltr"
                    className="text-start"
                    value={values.phone_primary}
                    disabled={locked.has('phone_primary')}
                    onValueChange={(value) => onChange('phone_primary', value)}
                />
            </FormField>
            <FormField
                label="العنوان"
                htmlFor="person-address"
                error={errors['person.address']}
                hint={hint('address')}
            >
                <Input
                    id="person-address"
                    value={values.address}
                    disabled={locked.has('address')}
                    onChange={(event) => onChange('address', event.target.value)}
                />
            </FormField>
            <FormField
                label="المحافظة"
                htmlFor="person-governorate"
                error={errors['person.governorate_id']}
                hint={hint('governorate_id')}
            >
                <ListSelect
                    id="person-governorate"
                    value={values.governorate_id}
                    items={lookups.governorates}
                    disabled={locked.has('governorate_id')}
                    onChange={(value) => {
                        onChange('governorate_id', value);
                        onChange('sector_id', null);
                        onChange('region_id', null);
                    }}
                />
            </FormField>
            <FormField
                label="القاطع"
                htmlFor="person-sector"
                error={errors['person.sector_id']}
                hint={hint('sector_id')}
            >
                <ListSelect
                    id="person-sector"
                    value={values.sector_id}
                    items={sectors}
                    disabled={locked.has('sector_id') || values.governorate_id === null}
                    onChange={(value) => {
                        onChange('sector_id', value);
                        onChange('region_id', null);
                    }}
                />
            </FormField>
            <FormField
                label="المنطقة"
                htmlFor="person-region"
                error={errors['person.region_id']}
                hint={hint('region_id')}
            >
                <ListSelect
                    id="person-region"
                    value={values.region_id}
                    items={regions}
                    disabled={locked.has('region_id') || values.sector_id === null}
                    onChange={(value) => onChange('region_id', value)}
                />
            </FormField>
            <FormField
                label="المهمة التنظيمية"
                htmlFor="person-org-task"
                error={errors['person.org_task_id']}
                hint={hint('org_task_id')}
            >
                <ListSelect
                    id="person-org-task"
                    value={values.org_task_id}
                    items={lookups.orgTasks}
                    disabled={locked.has('org_task_id')}
                    onChange={(value) => onChange('org_task_id', value)}
                />
            </FormField>
        </section>
    );
}
