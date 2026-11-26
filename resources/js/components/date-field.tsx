import { useId, useState } from 'react';
import type { ChangeEvent, ComponentProps } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import {
    dateInputError,
    formatDateInput,
    formatIsoDate,
    parseDisplayDate,
} from '@/lib/date-input';
import { cn } from '@/lib/utils';

type Props = Omit<
    ComponentProps<'input'>,
    'type' | 'inputMode' | 'name' | 'value' | 'defaultValue' | 'onChange'
> & {
    /** Name of the hidden input that carries the Y-m-d value to the server. */
    name?: string;
    /** Y-m-d. Pass it (with `onValueChange`) to control the field. */
    value?: string | null;
    defaultValue?: string | null;
    /** Called with Y-m-d, or '' while the text is empty, incomplete or impossible. */
    onValueChange?: (iso: string) => void;
};

/**
 * Chrome shows type="date" as mm/dd/yyyy in English, so the date is typed as dd-mm-yyyy
 * (the format of the letter). The server still receives Y-m-d, so nothing changes there.
 */
export function DateField({
    name,
    value,
    defaultValue,
    onValueChange,
    id,
    className,
    ...props
}: Props) {
    const errorId = useId();
    const [text, setText] = useState(formatIsoDate(value ?? defaultValue));
    const controlled = value !== undefined;
    const synced =
        controlled && (parseDisplayDate(text) ?? '') !== (value ?? '');
    const shown = synced ? formatIsoDate(value) : text;
    const iso = parseDisplayDate(shown) ?? '';
    const error = dateInputError(shown);

    const change = (event: ChangeEvent<HTMLInputElement>) => {
        const next = formatDateInput(event.target.value);

        setText(next);
        onValueChange?.(parseDisplayDate(next) ?? '');
    };

    return (
        <>
            <Input
                {...props}
                id={id}
                type="text"
                inputMode="numeric"
                dir="ltr"
                autoComplete="off"
                maxLength={10}
                placeholder="dd-mm-yyyy"
                value={shown}
                onChange={change}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? errorId : undefined}
                className={cn('text-start tabular-nums', className)}
            />
            {name && <input type="hidden" name={name} value={iso} />}
            <InputError id={errorId} message={error ?? undefined} />
        </>
    );
}
