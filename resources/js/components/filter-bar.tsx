import { CalendarRange, ChevronDown, ChevronUp } from 'lucide-react';
import { lazy, Suspense, useId, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Combobox } from '@/components/combobox';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { actionIcons } from '@/lib/action-icons';
import { rangeLabel } from '@/lib/date-input';
import { fromSelectValue, toSelectValue } from '@/lib/select-value';
import { cn } from '@/lib/utils';

export type FilterOption = { value: string; label: string };

type FieldProps = {
    label: string;
    htmlFor: string;
    children: ReactNode;
};

/** A filter with its visible label above it. */
export function FilterField({ label, htmlFor, children }: FieldProps) {
    return (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={htmlFor} className="text-muted-foreground">
                {label}
            </Label>
            {children}
        </div>
    );
}

type SelectProps = {
    label: string;
    value: string | number | undefined;
    options: FilterOption[];
    onChange: (value: string | null) => void;
    /** Only where «no choice» is not «all»: a status filter that defaults to open items. */
    allLabel?: string;
    disabled?: boolean;
    /** Why the filter is disabled, shown in place of the empty label. */
    disabledHint?: string;
};

/** A filter is set when it holds a value; a draft that picked «الكل» keeps '' and is not set. */
export function isFilterSet(value: string | number | null | undefined) {
    return toSelectValue(value) !== '';
}

/** A labelled, searchable select whose first choice, «الكل», clears the filter. */
export function FilterSelect({
    label,
    value,
    options,
    onChange,
    allLabel = 'الكل',
    disabled,
    disabledHint,
}: SelectProps) {
    const id = useId();

    return (
        <FilterField label={label} htmlFor={id}>
            <Combobox
                id={id}
                label={label}
                disabled={disabled}
                value={toSelectValue(value)}
                onValueChange={(next) => onChange(fromSelectValue(next))}
                options={options}
                emptyLabel={allLabel}
                disabledLabel={disabledHint}
                className={cn(
                    'min-h-11',
                    isFilterSet(value) && 'border-primary font-medium',
                )}
            />
        </FilterField>
    );
}

type TextProps = {
    label: string;
    value: string | number | undefined;
    onChange: (value: string) => void;
    numeric?: boolean;
    placeholder?: string;
};

export function FilterText({
    label,
    value,
    onChange,
    numeric = false,
    placeholder,
}: TextProps) {
    const id = useId();

    return (
        <FilterField label={label} htmlFor={id}>
            <Input
                id={id}
                value={value ?? ''}
                inputMode={numeric ? 'numeric' : undefined}
                placeholder={placeholder}
                className="min-h-11"
                onChange={(event) => onChange(event.target.value)}
            />
        </FilterField>
    );
}

// The calendar library is only needed once a list shows its period button, and most lists
// (the person search first) never do, so it stays out of the first load.
const DateRangePicker = lazy(() =>
    import('@/components/date-range-picker').then((module) => ({
        default: module.DateRangePicker,
    })),
);

type RangeProps = {
    from: string | undefined;
    to: string | undefined;
    onChange: (range: { from: string; to: string }) => void;
};

/**
 * The period of a list as one «الفترة» button that opens presets, a range calendar and typed
 * «من» and «إلى» fields. `onChange` runs on «تطبيق» and «مسح», and never with a start after the end.
 */
export function DateRangeFilter({ from, to, onChange }: RangeProps) {
    const id = useId();

    return (
        <div className="md:col-span-2">
            <FilterField label="الفترة" htmlFor={id}>
                <Suspense
                    fallback={
                        <Button
                            id={id}
                            type="button"
                            variant="outline"
                            icon={CalendarRange}
                            disabled
                            className="min-h-11 w-full justify-start font-normal"
                        >
                            <span>{rangeLabel(from ?? '', to ?? '')}</span>
                        </Button>
                    }
                >
                    <DateRangePicker
                        id={id}
                        from={from}
                        to={to}
                        onChange={onChange}
                    />
                </Suspense>
            </FilterField>
        </div>
    );
}

type Props = {
    children?: ReactNode;
    /** The search box, where the page has one: first, and two columns wide. */
    search?: ReactNode;
    /** Secondary filters, folded behind «فلاتر إضافية (n)». */
    extra?: ReactNode;
    extraActiveCount?: number;
    /** No card: one row, for a page with a search box and a few selects. */
    compact?: boolean;
    activeCount: number;
    onClear: () => void;
    /** Only for a page that applies its filters on a button, not as they change. */
    onApply?: () => void;
    applying?: boolean;
};

const GRID = 'grid grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] gap-3';

type ActionsProps = Pick<
    Props,
    'compact' | 'activeCount' | 'onClear' | 'onApply' | 'applying'
> & { more?: ReactNode };

function Actions({
    compact,
    activeCount,
    onClear,
    onApply,
    applying,
    more,
}: ActionsProps) {
    return (
        <div className="flex flex-wrap items-center justify-end gap-3">
            {more}
            {activeCount > 0 && (
                <>
                    {!compact && (
                        <Badge variant="secondary" className="tabular-nums">
                            الفلاتر المفعّلة: {activeCount}
                        </Badge>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        className="min-h-11"
                        icon={actionIcons.clearFilters}
                        onClick={onClear}
                    >
                        {compact ? 'مسح' : 'مسح الفلاتر'}
                    </Button>
                </>
            )}
            {onApply && (
                <Button
                    type="submit"
                    variant="secondary"
                    className="min-h-11"
                    icon={actionIcons.apply}
                    loading={applying}
                >
                    تطبيق
                </Button>
            )}
        </div>
    );
}

/**
 * The one filter area of every list and report page. It is one tree at every width: from md
 * the fields sit in a grid; below md they fold behind a «الفلاتر (n)» button, so a rotation
 * or a resize never remounts them and loses a typed value or an open list.
 */
export function FilterBar({
    children,
    search,
    extra,
    extraActiveCount = 0,
    compact = false,
    activeCount,
    onClear,
    onApply,
    applying,
}: Props) {
    const panelId = useId();
    const extraId = useId();
    const [open, setOpen] = useState(false);
    const [moreOpen, setMoreOpen] = useState(extraActiveCount > 0);
    const foldable = Boolean(children) || Boolean(extra);
    const folded = foldable && !open && 'max-md:hidden';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onApply?.();
        setOpen(false);
    };

    const more = extra && (
        <Button
            type="button"
            variant="ghost"
            className="min-h-11"
            icon={moreOpen ? ChevronUp : ChevronDown}
            aria-expanded={moreOpen}
            aria-controls={extraId}
            onClick={() => setMoreOpen(!moreOpen)}
        >
            <span className="tabular-nums">
                فلاتر إضافية ({extraActiveCount})
            </span>
        </Button>
    );
    const actions = (Boolean(extra) || Boolean(onApply) || activeCount > 0) && (
        <Actions
            compact={compact}
            activeCount={activeCount}
            onClear={onClear}
            onApply={onApply}
            applying={applying}
            more={more}
        />
    );

    return (
        <form
            role="search"
            aria-label="الفلاتر"
            onSubmit={submit}
            className="space-y-3"
        >
            <div
                className={cn(
                    'space-y-3',
                    !compact &&
                        'rounded-xl border bg-card p-4 text-card-foreground shadow',
                )}
            >
                <div className={cn(GRID, 'md:items-end')}>
                    {search && <div className="md:col-span-2">{search}</div>}
                    {foldable && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:hidden"
                            icon={actionIcons.filters}
                            aria-expanded={open}
                            aria-controls={panelId}
                            onClick={() => setOpen(!open)}
                        >
                            <span className="tabular-nums">
                                الفلاتر ({activeCount})
                            </span>
                        </Button>
                    )}
                    <div
                        id={panelId}
                        className={cn('grid gap-3 md:contents', folded)}
                    >
                        {children}
                    </div>
                    {compact && (
                        <div className={cn('md:contents', folded)}>
                            {actions}
                        </div>
                    )}
                </div>
                {extra && (
                    <div
                        id={extraId}
                        hidden={!moreOpen}
                        className={cn(GRID, folded)}
                    >
                        {extra}
                    </div>
                )}
                {!compact && actions && (
                    <div className={cn(folded)}>{actions}</div>
                )}
            </div>
        </form>
    );
}
