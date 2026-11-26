import { useId, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Combobox } from '@/components/combobox';
import { DateField } from '@/components/date-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { actionIcons } from '@/lib/action-icons';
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

type RangeProps = {
    from: string | undefined;
    to: string | undefined;
    onChange: (range: { from: string; to: string }) => void;
};

/** «من تاريخ» and «إلى تاريخ» side by side, as one group. */
export function DateRangeFilter({ from, to, onChange }: RangeProps) {
    const fromId = useId();
    const toId = useId();

    return (
        <div
            role="group"
            aria-label="الفترة"
            className="grid grid-cols-2 gap-3 md:col-span-2"
        >
            <FilterField label="من تاريخ" htmlFor={fromId}>
                <DateField
                    id={fromId}
                    className="min-h-11"
                    value={from ?? ''}
                    onValueChange={(next) =>
                        onChange({ from: next, to: to ?? '' })
                    }
                />
            </FilterField>
            <FilterField label="إلى تاريخ" htmlFor={toId}>
                <DateField
                    id={toId}
                    className="min-h-11"
                    value={to ?? ''}
                    onValueChange={(next) =>
                        onChange({ from: from ?? '', to: next })
                    }
                />
            </FilterField>
        </div>
    );
}

type Props = {
    children?: ReactNode;
    /** The search box, where the page has one: first, and two columns wide. */
    search?: ReactNode;
    activeCount: number;
    onClear: () => void;
    /** Only for a page that applies its filters on a button, not as they change. */
    onApply?: () => void;
    applying?: boolean;
};

function ClearButton({
    activeCount,
    onClear,
}: Pick<Props, 'activeCount' | 'onClear'>) {
    return (
        <>
            <Badge variant="secondary" className="tabular-nums">
                الفلاتر المفعّلة: {activeCount}
            </Badge>
            <Button
                type="button"
                variant="ghost"
                className="min-h-11"
                icon={actionIcons.clearFilters}
                onClick={onClear}
            >
                مسح الفلاتر
            </Button>
        </>
    );
}

function DesktopFilters({
    children,
    search,
    activeCount,
    onClear,
    onApply,
    applying,
}: Props) {
    const submit = (event: FormEvent) => {
        event.preventDefault();
        onApply?.();
    };

    return (
        <form
            role="search"
            aria-label="الفلاتر"
            onSubmit={submit}
            className="space-y-3 rounded-lg border bg-card p-4 text-card-foreground"
        >
            <div className="grid grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] gap-3">
                {search && <div className="md:col-span-2">{search}</div>}
                {children}
            </div>
            {(onApply || activeCount > 0) && (
                <div className="flex flex-wrap items-center justify-end gap-3">
                    {activeCount > 0 && (
                        <ClearButton
                            activeCount={activeCount}
                            onClear={onClear}
                        />
                    )}
                    {onApply && (
                        <Button
                            type="submit"
                            className="min-h-11"
                            icon={actionIcons.apply}
                            loading={applying}
                        >
                            تطبيق
                        </Button>
                    )}
                </div>
            )}
        </form>
    );
}

function MobileFilters({
    children,
    search,
    activeCount,
    onClear,
    onApply,
    applying,
}: Props) {
    const [open, setOpen] = useState(false);

    const apply = () => {
        onApply?.();
        setOpen(false);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onApply?.();
    };

    return (
        <form
            role="search"
            aria-label="الفلاتر"
            onSubmit={submit}
            className="space-y-3"
        >
            {search}
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 w-full"
                        icon={actionIcons.filters}
                    >
                        <span className="tabular-nums">
                            الفلاتر ({activeCount})
                        </span>
                    </Button>
                </SheetTrigger>
                <SheetContent side="bottom" className="max-h-[90vh]">
                    <SheetHeader>
                        <SheetTitle>الفلاتر</SheetTitle>
                        <SheetDescription className="sr-only">
                            اختر الفلاتر ثم اضغط تطبيق.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="flex flex-col gap-3 overflow-y-auto px-4">
                        {children}
                    </div>
                    <SheetFooter className="flex-row gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 flex-1"
                            icon={actionIcons.clearFilters}
                            onClick={onClear}
                        >
                            مسح
                        </Button>
                        <Button
                            type="button"
                            className="min-h-11 flex-1"
                            icon={actionIcons.apply}
                            loading={applying}
                            onClick={apply}
                        >
                            تطبيق
                        </Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>
        </form>
    );
}

/** The one filter area of every list and report page: a grid on desktop, a sheet on a phone. */
export function FilterBar(props: Props) {
    const isMobile = useIsMobile();

    return isMobile ? (
        <MobileFilters {...props} />
    ) : (
        <DesktopFilters {...props} />
    );
}
