import { CalendarCheck, CalendarDays, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type {
    ChangeEvent,
    ComponentProps,
    KeyboardEvent,
    RefObject,
} from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    calendarStart,
    dateToIso,
    isoToDate,
    todayDate,
} from '@/lib/date-calendar';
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
    /** Typed field only: the range picker's inputs sit inside a calendar already. */
    withCalendar?: boolean;
};

type PanelProps = {
    selected: string;
    notAfterToday: boolean;
    onPick: (iso: string) => void;
};

/** The calendar inside the popover, with its «اليوم» and «مسح» buttons. */
function DatePanel({ selected, notAfterToday, onPick }: PanelProps) {
    const chosen = isoToDate(selected);
    const today = todayDate();
    const disabled = [
        { before: new Date(1900, 0, 2) },
        ...(notAfterToday ? [{ after: today }] : []),
    ];
    const end = notAfterToday
        ? today
        : new Date(today.getFullYear() + 10, 11, 31);

    return (
        <div className="grid gap-3">
            <Calendar
                mode="single"
                required
                captionLayout="dropdown"
                selected={chosen}
                defaultMonth={chosen ?? today}
                startMonth={calendarStart()}
                endMonth={end}
                disabled={disabled}
                onSelect={(day) => onPick(dateToIso(day))}
            />
            <div className="flex justify-between gap-2 border-t pt-3">
                <Button
                    type="button"
                    variant="secondary"
                    icon={CalendarCheck}
                    onClick={() => onPick(todayIso())}
                >
                    اليوم
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    icon={X}
                    onClick={() => onPick('')}
                >
                    مسح
                </Button>
            </div>
        </div>
    );
}

type PopoverProps = PanelProps & {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    disabled?: boolean;
    /** The typed field: it gets the focus back when the calendar closes. */
    field: RefObject<HTMLInputElement | null>;
};

/** True while the focus is still in the closing calendar, or nowhere. */
function focusStayed(calendar: HTMLElement | null): boolean {
    const active = document.activeElement;

    return (
        active === null ||
        active === document.body ||
        (calendar?.contains(active) ?? false)
    );
}

/** The calendar button and its popover. */
function CalendarPopover({
    open,
    onOpenChange,
    disabled,
    field,
    ...panel
}: PopoverProps) {
    const content = useRef<HTMLDivElement>(null);

    return (
        <Popover open={open} onOpenChange={onOpenChange}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    icon={CalendarDays}
                    aria-label="فتح التقويم"
                    disabled={disabled}
                    className="size-11 shrink-0 px-0 md:size-9"
                />
            </PopoverTrigger>
            <PopoverContent
                ref={content}
                align="end"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    content.current
                        ?.querySelector<HTMLElement>(
                            '[role="gridcell"] button[tabindex="0"]',
                        )
                        ?.focus();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();

                    // Back to the field, unless the user already moved on while the calendar was closing:
                    // what they type next must never land in the date.
                    if (focusStayed(content.current)) {
                        field.current?.focus();
                    }
                }}
            >
                <DatePanel {...panel} />
            </PopoverContent>
        </Popover>
    );
}

/**
 * Chrome shows type="date" as mm/dd/yyyy in English, so the date is typed as dd-mm-yyyy
 * (the format of the letter), or picked from the calendar beside the field. The server still
 * receives Y-m-d, so nothing changes there.
 */
export function DatePicker({
    name,
    value,
    defaultValue,
    onValueChange,
    notAfterToday = false,
    withCalendar = true,
    id,
    className,
    ...props
}: Props) {
    const errorId = useId();
    const hidden = useRef<HTMLInputElement>(null);
    const field = useRef<HTMLInputElement>(null);
    const initial = formatIsoDate(value ?? defaultValue);
    const max = notAfterToday ? todayIso() : null;
    const [text, setText] = useState(initial);
    const [left, setLeft] = useState(false);
    const [open, setOpen] = useState(false);
    const controlled = value !== undefined;
    const lastEmitted = useRef(value ?? '');
    // A controlled field has no later chance to explain why its typed text is not applied.
    const error = dateInputError(text, left || controlled, max);
    // A half-typed date goes to the server as typed, so it answers with its own error
    // instead of silently saving the record without a date.
    const typed = typedDateValue(text, max);
    const submitted = typed || text.trim();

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

    const emit = (iso: string) => {
        lastEmitted.current = iso;
        onValueChange?.(iso);
    };

    const change = (event: ChangeEvent<HTMLInputElement>) => {
        const next = formatDateInput(event.target.value);
        const applied = typedDateValue(next, max);

        setText(next);
        setLeft(false);

        if (applied !== null) {
            emit(applied);
        }
    };

    const pick = (iso: string) => {
        setText(formatIsoDate(iso));
        setLeft(false);
        emit(iso);
        setOpen(false);
    };

    const openWithArrow = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.altKey && event.key === 'ArrowDown') {
            event.preventDefault();
            setOpen(true);
        }

        props.onKeyDown?.(event);
    };

    return (
        <>
            <div className="flex items-center gap-2">
                <Input
                    {...props}
                    ref={field}
                    id={id}
                    type="text"
                    inputMode="numeric"
                    dir="ltr"
                    autoComplete="off"
                    maxLength={10}
                    placeholder="يوم-شهر-سنة"
                    value={text}
                    onChange={change}
                    onKeyDown={openWithArrow}
                    onBlur={(event) => {
                        setLeft(true);
                        props.onBlur?.(event);
                    }}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? errorId : undefined}
                    className={cn('text-end tabular-nums', className)}
                />
                {withCalendar && (
                    <CalendarPopover
                        open={open}
                        onOpenChange={setOpen}
                        disabled={props.disabled || props.readOnly}
                        field={field}
                        selected={typed ?? ''}
                        notAfterToday={notAfterToday}
                        onPick={pick}
                    />
                )}
            </div>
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

