import type { ChangeEvent, ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { normalizeDigitsOnly, normalizeNumericInput } from '@/lib/format';

type Props = Omit<
    ComponentProps<'input'>,
    'type' | 'inputMode' | 'onChange'
> & {
    /** Allow a decimal point (amounts); identifiers keep digits only. */
    decimal?: boolean;
    onValueChange?: (value: string) => void;
};

/** Numeric field that turns Arabic-Indic and Persian digits into Western digits as the user types. */
export function NumericInput({
    decimal = false,
    onValueChange,
    ...props
}: Props) {
    const handleChange = (event: ChangeEvent<HTMLInputElement>) => {
        const normalize = decimal ? normalizeNumericInput : normalizeDigitsOnly;

        event.target.value = normalize(event.target.value);
        onValueChange?.(event.target.value);
    };

    return (
        <Input
            autoComplete="off"
            {...props}
            type="text"
            inputMode={decimal ? 'decimal' : 'numeric'}
            onChange={handleChange}
        />
    );
}
