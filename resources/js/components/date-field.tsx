import { useEffect, useId, useRef, useState } from 'react';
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
    const hidden = useRef<HTMLInputElement>(null);
    const initial = formatIsoDate(value ?? defaultValue);
    const [text, setText] = useState(initial);
    const [left, setLeft] = useState(false);
    const controlled = value !== undefined;
    const synced =
        controlled && (parseDisplayDate(text) ?? '') !== (value ?? '');
    const shown = synced ? formatIsoDate(value) : text;
    const iso = parseDisplayDate(shown) ?? '';
    const error = dateInputError(shown, left);
    // A half-typed date goes to the server as typed, so it answers with its own error
    // instead of silently saving the record without a date.
    const submitted = iso || shown.trim();

    useEffect(() => {
        const form = hidden.current?.form;
        const reset = () => {
            setText(initial);
            setLeft(false);
        };

        form?.addEventListener('reset', reset);

        return () => form?.removeEventListener('reset', reset);
    }, [initial]);

    const change = (event: ChangeEvent<HTMLInputElement>) => {
        const next = formatDateInput(event.target.value);

        setText(next);
        setLeft(false);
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
                placeholder="يوم-شهر-سنة"
                value={shown}
                onChange={change}
                onBlur={(event) => {
                    setLeft(true);
                    props.onBlur?.(event);
                }}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? errorId : undefined}
                className={cn('text-start tabular-nums', className)}
            />
            {name && (
                <input
                    ref={hidden}
                    type="hidden"
                    name={name}
                    value={submitted}
                />
            )}
            <InputError id={errorId} message={error ?? undefined} />
        </>
    );
}
