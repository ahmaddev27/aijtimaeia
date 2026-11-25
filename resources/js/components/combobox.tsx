import { ChevronsUpDown } from 'lucide-react';
import { useEffect, useId, useMemo, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';
import { filterOptions, MAX_VISIBLE, moveActive } from '@/lib/combobox';
import type { ComboboxOption } from '@/lib/combobox';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    /** Name of the hidden input that carries the chosen value in a plain form. */
    name?: string;
    value: string;
    onValueChange: (value: string) => void;
    options: ComboboxOption[];
    emptyLabel?: string;
    disabled?: boolean;
    className?: string;
    'aria-invalid'?: boolean;
};

/**
 * A searchable select for long lists (about 600 org tasks, 100 regions), built on the
 * accessible combobox + listbox pattern: arrow keys, Enter, Escape, no new dependency.
 */
export function Combobox({
    id,
    name,
    value,
    onValueChange,
    options,
    emptyLabel = '— اختر —',
    disabled = false,
    className,
    'aria-invalid': invalid,
}: Props) {
    const listId = useId();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const selected = options.find((option) => option.value === value);
    const items = useMemo(() => {
        const found = filterOptions(options, query).slice(0, MAX_VISIBLE);

        return query.trim() === ''
            ? [{ value: '', label: emptyLabel }, ...found]
            : found;
    }, [options, query, emptyLabel]);
    const activeId = `${listId}-${active}`;

    useEffect(() => {
        if (open) {
            document
                .getElementById(activeId)
                ?.scrollIntoView({ block: 'nearest' });
        }
    }, [open, activeId]);

    const show = () => {
        const index = items.findIndex((item) => item.value === value);

        setQuery('');
        setActive(Math.max(index, 0));
        setOpen(true);
    };

    const close = () => {
        setOpen(false);
        setQuery('');
    };

    const choose = (item: ComboboxOption | undefined) => {
        if (item) {
            onValueChange(item.value);
        }

        close();
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        const move = (step: number) => {
            event.preventDefault();

            if (open) {
                setActive((index) => moveActive(index, step, items.length));
            } else {
                show();
            }
        };

        if (event.key === 'ArrowDown') {
            move(1);
        } else if (event.key === 'ArrowUp') {
            move(-1);
        } else if (event.key === 'Enter' && open) {
            event.preventDefault();
            choose(items[active]);
        } else if (event.key === 'Escape' && open) {
            event.preventDefault();
            event.stopPropagation();
            close();
        } else if (event.key === 'Tab') {
            close();
        }
    };

    return (
        <div className="relative">
            <Input
                id={id}
                role="combobox"
                aria-expanded={open}
                aria-controls={listId}
                aria-autocomplete="list"
                aria-activedescendant={open ? activeId : undefined}
                aria-invalid={invalid}
                autoComplete="off"
                disabled={disabled}
                value={open ? query : (selected?.label ?? '')}
                placeholder={selected?.label ?? emptyLabel}
                className={cn('pe-9', className)}
                onFocus={show}
                onClick={() => !open && show()}
                onBlur={close}
                onKeyDown={onKeyDown}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setActive(0);
                    setOpen(true);
                }}
            />
            <ChevronsUpDown
                aria-hidden
                className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
            />
            {name && <input type="hidden" name={name} value={value} />}
            {open && (
                <ul
                    id={listId}
                    role="listbox"
                    className="absolute inset-x-0 z-50 mt-1 max-h-60 overflow-y-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md"
                >
                    {items.length === 0 && (
                        <li className="px-2 py-2 text-sm text-muted-foreground">
                            لا نتائج مطابقة
                        </li>
                    )}
                    {items.map((item, index) => (
                        <li
                            key={item.value || 'empty'}
                            id={`${listId}-${index}`}
                            role="option"
                            aria-selected={item.value === value}
                            className={cn(
                                'cursor-pointer rounded-sm px-2 py-2.5 text-sm md:py-1.5',
                                index === active &&
                                    'bg-accent text-accent-foreground',
                                item.value === '' && 'text-muted-foreground',
                            )}
                            onMouseDown={(event) => event.preventDefault()}
                            onMouseEnter={() => setActive(index)}
                            onClick={() => choose(item)}
                        >
                            {item.label}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
