import { Lock } from 'lucide-react';
import { Combobox } from '@/components/combobox';
import { DateField } from '@/components/date-field';
import { FormField, FormGrid } from '@/components/form-field';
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
import { formatIsoDate } from '@/lib/date-input';
import { FIELD_LIMITS } from '@/lib/field-limits';

const NONE = 'none';

const LOCK_TIP =
    'من بيانات الشخص؛ لتعديلها استخدم تعديل البيانات وإنشاء دراسة حالة';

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
            onValueChange={(next) =>
                onChange(next === NONE ? null : Number(next))
            }
        >
            <SelectTrigger id={id} className="min-h-11 w-full">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>— اختر —</SelectItem>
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

/** A value that came from the person record: read-only text with a lock, not a grey disabled input. */
function LockedValue({
    id,
    label,
    text,
}: {
    id: string;
    label: string;
    text: string;
}) {
    return (
        <div
            id={id}
            role="textbox"
            aria-label={label}
            aria-readonly="true"
            tabIndex={0}
            title={LOCK_TIP}
            className="flex min-h-11 items-center gap-2 rounded-md border bg-muted/40 px-3 text-sm"
        >
            <Lock
                aria-hidden
                className="size-4 shrink-0 text-muted-foreground"
            />
            <span className="min-w-0 break-words">{text || '—'}</span>
            <span className="sr-only">{LOCK_TIP}</span>
        </div>
    );
}

const nameOf = (items: NamedItem[], id: number | null) =>
    items.find((item) => item.id === id)?.name ?? '';

const labelOf = (options: Option[], value: string) =>
    options.find((option) => option.value === value)?.label ?? '';

const toOptions = (items: NamedItem[]) =>
    items.map((item) => ({ value: String(item.id), label: item.name }));

const toId = (value: string) => (value === '' ? null : Number(value));

/** Who the person is. A field with a stored value shows as a locked value unless editing is open. */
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
    const fixed = (key: keyof PersonFields) => locked.has(key);

    return (
        <FormGrid>
            <FormField
                label="الاسم"
                htmlFor="person-full-name"
                error={errors['person.full_name']}
                required
            >
                {fixed('full_name') || existing ? (
                    <LockedValue
                        id="person-full-name"
                        label="الاسم"
                        text={values.full_name}
                    />
                ) : (
                    <Input
                        id="person-full-name"
                        maxLength={FIELD_LIMITS.fullName}
                        value={values.full_name}
                        onChange={(event) =>
                            onChange('full_name', event.target.value)
                        }
                    />
                )}
            </FormField>
            <FormField
                label="الجنس"
                htmlFor="person-gender"
                error={errors['person.gender']}
                required
            >
                {fixed('gender') ? (
                    <LockedValue
                        id="person-gender"
                        label="الجنس"
                        text={labelOf(genders, values.gender)}
                    />
                ) : (
                    <OptionSelect
                        id="person-gender"
                        value={values.gender}
                        options={genders}
                        onChange={(value) => onChange('gender', value)}
                    />
                )}
            </FormField>
            <FormField
                label="تاريخ الميلاد"
                htmlFor="person-birth-date"
                error={errors['person.birth_date']}
            >
                {fixed('birth_date') ? (
                    <LockedValue
                        id="person-birth-date"
                        label="تاريخ الميلاد"
                        text={formatIsoDate(values.birth_date)}
                    />
                ) : (
                    <DateField
                        id="person-birth-date"
                        value={values.birth_date}
                        onValueChange={(value) => onChange('birth_date', value)}
                    />
                )}
            </FormField>
            <FormField
                label="الحالة الاجتماعية"
                htmlFor="person-marital-status"
                error={errors['person.marital_status']}
                required
            >
                {fixed('marital_status') ? (
                    <LockedValue
                        id="person-marital-status"
                        label="الحالة الاجتماعية"
                        text={labelOf(maritalStatuses, values.marital_status)}
                    />
                ) : (
                    <OptionSelect
                        id="person-marital-status"
                        value={values.marital_status}
                        options={maritalStatuses}
                        onChange={(value) => onChange('marital_status', value)}
                    />
                )}
            </FormField>
            <FormField
                label="رقم الجوال"
                htmlFor="person-phone"
                error={errors['person.phone_primary']}
            >
                {fixed('phone_primary') ? (
                    <LockedValue
                        id="person-phone"
                        label="رقم الجوال"
                        text={values.phone_primary}
                    />
                ) : (
                    <NumericInput
                        id="person-phone"
                        maxLength={FIELD_LIMITS.caseStudyPhone}
                        dir="ltr"
                        className="text-start"
                        value={values.phone_primary}
                        onValueChange={(value) =>
                            onChange('phone_primary', value)
                        }
                    />
                )}
            </FormField>
            <FormField
                label="العنوان"
                htmlFor="person-address"
                error={errors['person.address']}
            >
                {fixed('address') ? (
                    <LockedValue
                        id="person-address"
                        label="العنوان"
                        text={values.address}
                    />
                ) : (
                    <Input
                        id="person-address"
                        maxLength={FIELD_LIMITS.address}
                        value={values.address}
                        onChange={(event) =>
                            onChange('address', event.target.value)
                        }
                    />
                )}
            </FormField>
            <FormField
                label="المحافظة"
                htmlFor="person-governorate"
                error={errors['person.governorate_id']}
            >
                {fixed('governorate_id') ? (
                    <LockedValue
                        id="person-governorate"
                        label="المحافظة"
                        text={nameOf(
                            lookups.governorates,
                            values.governorate_id,
                        )}
                    />
                ) : (
                    <ListSelect
                        id="person-governorate"
                        value={values.governorate_id}
                        items={lookups.governorates}
                        disabled={false}
                        onChange={(value) => {
                            onChange('governorate_id', value);
                            onChange('sector_id', null);
                            onChange('region_id', null);
                        }}
                    />
                )}
            </FormField>
            <FormField
                label="القاطع"
                htmlFor="person-sector"
                error={errors['person.sector_id']}
            >
                {fixed('sector_id') ? (
                    <LockedValue
                        id="person-sector"
                        label="القاطع"
                        text={nameOf(lookups.sectors, values.sector_id)}
                    />
                ) : (
                    <ListSelect
                        id="person-sector"
                        value={values.sector_id}
                        items={sectors}
                        disabled={values.governorate_id === null}
                        onChange={(value) => {
                            onChange('sector_id', value);
                            onChange('region_id', null);
                        }}
                    />
                )}
            </FormField>
            <FormField
                label="المنطقة"
                htmlFor="person-region"
                error={errors['person.region_id']}
            >
                {fixed('region_id') ? (
                    <LockedValue
                        id="person-region"
                        label="المنطقة"
                        text={nameOf(lookups.regions, values.region_id)}
                    />
                ) : (
                    <Combobox
                        id="person-region"
                        value={String(values.region_id ?? '')}
                        options={toOptions(regions)}
                        disabled={values.sector_id === null}
                        onValueChange={(value) =>
                            onChange('region_id', toId(value))
                        }
                    />
                )}
            </FormField>
            <FormField
                label="المهمة التنظيمية"
                htmlFor="person-org-task"
                error={errors['person.org_task_id']}
            >
                {fixed('org_task_id') ? (
                    <LockedValue
                        id="person-org-task"
                        label="المهمة التنظيمية"
                        text={nameOf(lookups.orgTasks, values.org_task_id)}
                    />
                ) : (
                    <Combobox
                        id="person-org-task"
                        value={String(values.org_task_id ?? '')}
                        options={toOptions(lookups.orgTasks)}
                        onValueChange={(value) =>
                            onChange('org_task_id', toId(value))
                        }
                    />
                )}
            </FormField>
        </FormGrid>
    );
}
