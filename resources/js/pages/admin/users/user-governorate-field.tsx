import { FormField } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { toOptions } from '@/lib/select-value';
import type { GovernorateOption } from './types';

type Props = {
    id: string;
    value: string;
    options: GovernorateOption[];
    error?: string;
    onChange: (value: string) => void;
};

/** The optional governorate of a user: it limits what the external-cases section shows them. */
export function UserGovernorateField({
    id,
    value,
    options,
    error,
    onChange,
}: Props) {
    return (
        <FormField
            label="المحافظة"
            htmlFor={id}
            error={error}
            hint="اختيارية. تحدّد المحافظة التي يرى المستخدم حالاتها في قسم الحالات الإنسانية."
        >
            <OptionSelect
                id={id}
                label="المحافظة"
                value={value}
                options={toOptions(options)}
                emptyLabel="بدون محافظة"
                onValueChange={onChange}
            />
        </FormField>
    );
}
