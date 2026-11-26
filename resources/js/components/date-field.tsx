import { useEffect, useId, useRef, useState } from 'react';
import type { ChangeEvent, ComponentProps } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import {
    dateInputError,
    formatDateInput,
    formatIsoDate,
    todayIso,
    typedDateValue,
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
    /** Birth dates: refuse a date after today (the server's `before_or_equal`). */
    notAfterToday?: boolean;
    /**
     * Called with Y-m-d when the text is a valid date, and with '' when it is emptied. While the
     * text is half-typed or impossible it is not called: the field shows an error instead.
     */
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
    notAfterToday = false,
    id,
    className,
    ...props
}: Props) {
    const errorId = useId();
    const hidden = useRef<HTMLInputElement>(null);
    const initial = formatIsoDate(value ?? defaultValue);
    const max = notAfterToday ? todayIso() : null;
    const [text, setText] = useState(initial);
    const [left, setLeft] = useState(false);
    const controlled = value !== undefined;
    const lastEmitted = useRef(value ?? '');
    // A controlled field has no later chance to explain why its typed text is not applied.
    const error = dateInputError(text, left || controlled, max);
    // A half-typed date goes to the server as typed, so it answers with its own error
    // instead of silently saving the record without a date.
    const submitted = typedDateValue(text, max) || text.trim();

    useEffect(() => {
        if (controlled && (value ?? '') !== lastEmitted.current) {
            lastEmitted.current = value ?? '';
            setText(formatIsoDate(value));
        }
    }, [controlled, value]);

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
        const applied = typedDateValue(next, max);

        if (applied !== null) {
            lastEmitted.current = applied;
            onValueChange?.(applied);
        }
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
                value={text}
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
