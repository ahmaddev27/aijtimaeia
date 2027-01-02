import type { ReactNode } from 'react';
import { DatePicker } from '@/components/date-picker';
import { FormField } from '@/components/form-field';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Input } from '@/components/ui/input';
import type { Option } from '@/lib/case-study';
import { isMissing, isRequired } from './form-values';
import type { MartyrFormApi, ScalarField } from './types';

export const YES_NO: Option[] = [
    { value: '1', label: 'نعم' },
    { value: '0', label: 'لا' },
];

type FieldProps = {
    api: MartyrFormApi;
    name: ScalarField;
    label: string;
    wide?: boolean;
};

export const fieldId = (name: string): string =>
    `martyr-${name.replaceAll('.', '-')}`;

/** Label, star, «ناقص» mark and server error of one field of the record. */
function RecordField({
    api,
    name,
    label,
    wide,
    children,
}: FieldProps & { children: (id: string) => ReactNode }) {
    const required = api.staff
        ? name === 'full_name'
        : isRequired(api.values, name);

    return (
        <FormField
            label={label}
            htmlFor={fieldId(name)}
            error={api.errors[name]}
            required={required}
            missing={isMissing(api.values, name)}
            wide={wide}
        >
            {children}
        </FormField>
    );
}

export function TextField({
    maxLength,
    ...field
}: FieldProps & { maxLength: number }) {
    const { api, name } = field;

    return (
        <RecordField {...field}>
            {(id) => (
                <Input
                    id={id}
                    className="min-h-11"
                    maxLength={maxLength}
                    value={api.values[name]}
                    onChange={(event) => api.change(name, event.target.value)}
                />
            )}
        </RecordField>
    );
}

export function DigitsField({
    maxLength,
    decimal,
    ...field
}: FieldProps & { maxLength: number; decimal?: boolean }) {
    const { api, name } = field;

    return (
        <RecordField {...field}>
            {(id) => (
                <NumericInput
                    id={id}
                    decimal={decimal}
                    className="min-h-11 text-start"
                    dir="ltr"
                    maxLength={maxLength}
                    value={api.values[name]}
                    onValueChange={(value) => api.change(name, value)}
                />
            )}
        </RecordField>
    );
}

export function SelectField({
    options,
    ...field
}: FieldProps & { options: Option[] }) {
    const { api, name, label } = field;

    return (
        <RecordField {...field}>
            {(id) => (
                <OptionSelect
                    id={id}
                    label={label}
                    value={api.values[name]}
                    options={options}
                    emptyLabel={api.staff ? undefined : null}
                    onValueChange={(value) => api.change(name, value)}
                />
            )}
        </RecordField>
    );
}

export function DateField(field: FieldProps) {
    const { api, name } = field;

    return (
        <RecordField {...field}>
            {(id) => (
                <DatePicker
                    id={id}
                    notAfterToday
                    value={api.values[name]}
                    onValueChange={(value) => api.change(name, value)}
                />
            )}
        </RecordField>
    );
}
