import { CalendarRange, Check, X } from 'lucide-react';
import { useId, useState } from 'react';
import type { DateRange } from 'react-day-picker';
import { DatePicker } from '@/components/date-picker';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useMediaQuery } from '@/hooks/use-media-query';
import {
    calendarStart,
    dateToIso,
    isoToDate,
    rangePresets,
    todayDate,
} from '@/lib/date-calendar';
import { formatIsoDate } from '@/lib/date-input';
import { isInvertedRange } from '@/lib/list-rules';
import { cn } from '@/lib/utils';

export type DateRangeValue = { from: string; to: string };

type Props = {
    id?: string;
    /** Y-m-d, or empty for no start. */
    from: string | undefined;
    to: string | undefined;
    /** Runs on «تطبيق» and «مسح» only, never on a half-picked range. */
    onChange: (range: DateRangeValue) => void;
    className?: string;
};

/** What the trigger button shows: both ends, one end, or the placeholder. */
export function rangeLabel(from: string, to: string): string {
    const start = formatIsoDate(from);
    const end = formatIsoDate(to);

    if (start && end) {
        return `${start} ← ${end}`;
    }

    if (start) {
        return `من ${start}`;
    }

    return end ? `حتى ${end}` : 'اختر الفترة';
}

type PanelProps = {
    initial: DateRangeValue;
    onApply: (range: DateRangeValue) => void;
};

function toRange(value: DateRangeValue): DateRange | undefined {
    const from = isoToDate(value.from);

    return from || isoToDate(value.to)
        ? { from, to: isoToDate(value.to) }
        : undefined;
}

function Presets({
    draft,
    onPick,
}: {
    draft: DateRangeValue;
    onPick: (range: DateRangeValue) => void;
}) {
    return (
        <div
            role="group"
            aria-label="فترات جاهزة"
            className="flex flex-wrap gap-2 md:w-36 md:flex-col md:flex-nowrap"
        >
            {rangePresets().map((preset) => {
                const active =
                    preset.from === draft.from && preset.to === draft.to;

                return (
                    <Button
                        key={preset.key}
                        type="button"
                        size="sm"
                        variant={active ? 'default' : 'outline'}
                        aria-pressed={active}
                        icon={active ? Check : undefined}
                        onClick={() =>
                            onPick({ from: preset.from, to: preset.to })
                        }
                    >
                        {preset.label}
                    </Button>
                );
            })}
        </div>
    );
}

/** The popover body. It is mounted per opening, so its draft starts from the applied range. */
function RangePanel({ initial, onApply }: PanelProps) {
    const fromId = useId();
    const toId = useId();
    const desktop = useMediaQuery('(min-width: 768px)', true);
    const [draft, setDraft] = useState(initial);
    const [month, setMonth] = useState(
        isoToDate(initial.from) ?? isoToDate(initial.to) ?? todayDate(),
    );
    const inverted = isInvertedRange(draft.from, draft.to);
    const today = todayDate();

    const show = (range: DateRangeValue) => {
        setDraft(range);
        setMonth(isoToDate(range.from) ?? isoToDate(range.to) ?? month);
    };

    return (
        <div className="grid gap-3 md:grid-cols-[auto_1fr] md:gap-4">
            <Presets draft={draft} onPick={show} />
            <div className="grid content-start gap-3">
                <Calendar
                    mode="range"
                    captionLayout="dropdown"
                    numberOfMonths={desktop ? 2 : 1}
                    month={month}
                    onMonthChange={setMonth}
                    selected={toRange(draft)}
                    startMonth={calendarStart()}
                    endMonth={new Date(today.getFullYear() + 10, 11, 31)}
                    disabled={{ before: new Date(1900, 0, 2) }}
                    onSelect={(range) =>
                        setDraft({
                            from: range?.from ? dateToIso(range.from) : '',
                            to: range?.to ? dateToIso(range.to) : '',
                        })
                    }
                />
                <div className="sticky bottom-0 -mb-3 grid gap-3 border-t bg-popover pt-3 pb-3 md:grid-cols-[1fr_1fr_auto] md:items-end">
                    <div className="grid gap-1.5">
                        <Label
                            htmlFor={fromId}
                            className="text-muted-foreground"
                        >
                            من
                        </Label>
                        <DatePicker
                            id={fromId}
                            withCalendar={false}
                            value={draft.from}
                            onValueChange={(from) =>
                                setDraft({ ...draft, from })
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label
                            htmlFor={toId}
                            className="text-muted-foreground"
                        >
                            إلى
                        </Label>
                        <DatePicker
                            id={toId}
                            withCalendar={false}
                            value={draft.to}
                            onValueChange={(to) => setDraft({ ...draft, to })}
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            icon={Check}
                            disabled={inverted}
                            onClick={() => onApply(draft)}
                        >
                            تطبيق
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            icon={X}
                            onClick={() => onApply({ from: '', to: '' })}
                        >
                            مسح
                        </Button>
                    </div>
                    {inverted && (
                        <p
                            role="alert"
                            className="text-sm text-destructive md:col-span-3"
                        >
                            تاريخ البداية بعد تاريخ النهاية.
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}

/**
 * One button for a whole period: it shows the chosen range and opens presets, a range
 * calendar (two months from md, one below) and typed «من» and «إلى» fields.
 */
export function DateRangePicker({ id, from, to, onChange, className }: Props) {
    const [open, setOpen] = useState(false);
    const applied = { from: from ?? '', to: to ?? '' };
    const set = applied.from !== '' || applied.to !== '';

    const apply = (range: DateRangeValue) => {
        setOpen(false);

        if (range.from !== applied.from || range.to !== applied.to) {
            onChange(range);
        }
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button"
                    variant="outline"
                    icon={CalendarRange}
                    aria-haspopup="dialog"
                    className={cn(
                        'min-h-11 w-full justify-start font-normal',
                        set && 'border-primary font-medium',
                        className,
                    )}
                >
                    <span>{rangeLabel(applied.from, applied.to)}</span>
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                collisionPadding={12}
                className="max-h-[var(--radix-popover-content-available-height)] w-auto overflow-y-auto"
            >
                <RangePanel initial={applied} onApply={apply} />
            </PopoverContent>
        </Popover>
    );
}
