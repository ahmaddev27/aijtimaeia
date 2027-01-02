import { FormField, FormGrid } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { actionIcons } from '@/lib/action-icons';
import { fieldId, YES_NO } from './fields';
import { MARTYR_LIMITS } from './form-values';
import type { MartyrFormApi, SpouseRow } from './types';

type Props = {
    api: MartyrFormApi;
    index: number;
    title: string;
    onRemove: () => void;
};

export function SpouseCard({ api, index, title, onRemove }: Props) {
    const row = api.values.spouses[index];
    const path = (key: keyof SpouseRow) => `spouses.${index}.${key}`;
    const set = (key: keyof SpouseRow, value: string) =>
        api.change(
            'spouses',
            api.values.spouses.map((spouse, at) =>
                at === index ? { ...spouse, [key]: value } : spouse,
            ),
        );
    const heading = `${title} ${index + 1}`;

    return (
        <fieldset className="grid gap-3 rounded-lg border p-3">
            <legend className="px-1 text-sm font-bold">{heading}</legend>
            <FormGrid>
                <FormField
                    label="الاسم"
                    htmlFor={fieldId(path('full_name'))}
                    error={api.errors[path('full_name')]}
                    missing={row.full_name.trim() === ''}
                    required={!api.staff}
                    wide
                >
                    <Input
                        id={fieldId(path('full_name'))}
                        className="min-h-11"
                        maxLength={MARTYR_LIMITS.name}
                        value={row.full_name}
                        onChange={(event) =>
                            set('full_name', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    label="رقم الهوية"
                    htmlFor={fieldId(path('national_id'))}
                    error={api.errors[path('national_id')]}
                >
                    <NumericInput
                        id={fieldId(path('national_id'))}
                        className="min-h-11 text-start"
                        dir="ltr"
                        maxLength={MARTYR_LIMITS.nationalId}
                        value={row.national_id}
                        onValueChange={(value) => set('national_id', value)}
                    />
                </FormField>
                <FormField
                    label="على قيد الحياة"
                    htmlFor={fieldId(path('is_alive'))}
                    error={api.errors[path('is_alive')]}
                >
                    <OptionSelect
                        id={fieldId(path('is_alive'))}
                        label="على قيد الحياة"
                        value={row.is_alive}
                        options={YES_NO}
                        onValueChange={(value) => set('is_alive', value)}
                    />
                </FormField>
            </FormGrid>
            <Button
                type="button"
                variant="ghost"
                className="min-h-11 justify-self-start"
                icon={actionIcons.delete}
                aria-label={`حذف ${heading}`}
                onClick={onRemove}
            >
                حذف
            </Button>
        </fieldset>
    );
}
