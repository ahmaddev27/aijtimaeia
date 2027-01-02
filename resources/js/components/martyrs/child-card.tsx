import { DatePicker } from '@/components/date-picker';
import { FormField, FormGrid } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import { fieldId } from './fields';
import { MARTYR_LIMITS } from './form-values';
import type { ChildRow, MartyrFormApi } from './types';

export function ChildCard({
    api,
    index,
}: {
    api: MartyrFormApi;
    index: number;
}) {
    const row = api.values.children[index];
    const set = (key: keyof ChildRow, value: string) =>
        api.change(
            'children',
            api.values.children.map((child, at) =>
                at === index ? { ...child, [key]: value } : child,
            ),
        );
    const field = (key: keyof ChildRow, label: string) => ({
        label,
        htmlFor: fieldId(`children.${index}.${key}`),
        error: api.errors[`children.${index}.${key}`],
        missing: row[key].trim() === '',
        required: !api.staff,
    });

    return (
        <fieldset className="grid gap-3 rounded-lg border p-3">
            <legend className="px-1 text-sm font-bold">
                الابن/ة {index + 1}
            </legend>
            <FormGrid>
                <FormField {...field('full_name', 'الاسم')} wide>
                    {(id) => (
                        <Input
                            id={id}
                            className="min-h-11"
                            maxLength={MARTYR_LIMITS.name}
                            value={row.full_name}
                            onChange={(event) =>
                                set('full_name', event.target.value)
                            }
                        />
                    )}
                </FormField>
                <FormField {...field('gender', 'الجنس')}>
                    {(id) => (
                        <OptionSelect
                            id={id}
                            label="الجنس"
                            value={row.gender}
                            options={api.options.genders}
                            onValueChange={(value) => set('gender', value)}
                        />
                    )}
                </FormField>
                <FormField {...field('birth_date', 'تاريخ الميلاد')}>
                    {(id) => (
                        <DatePicker
                            id={id}
                            notAfterToday
                            value={row.birth_date}
                            onValueChange={(value) => set('birth_date', value)}
                        />
                    )}
                </FormField>
                <FormField {...field('health_status', 'الحالة الصحية')}>
                    {(id) => (
                        <OptionSelect
                            id={id}
                            label="الحالة الصحية"
                            value={row.health_status}
                            options={api.options.health_statuses}
                            onValueChange={(value) =>
                                set('health_status', value)
                            }
                        />
                    )}
                </FormField>
            </FormGrid>
        </fieldset>
    );
}
