import { ChevronsUpDown } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';
import type { KeyboardEvent } from 'react';
import { OptionList, useListbox } from '@/components/combobox-list';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { UNAVAILABLE_LABEL } from '@/lib/combobox';
import type { ComboboxOption } from '@/lib/combobox';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    /** Name of the hidden input that carries the chosen value in a plain form. */
    name?: string;
    value: string;
    onValueChange: (value: string) => void;
    options: ComboboxOption[];
    /** The «no selection» row: «الكل» in a filter, «— اختر —» in a form; null for a required field. */
    emptyLabel?: string | null;
    /** Shown instead of the empty label while the field is disabled, to say why. */
    disabledLabel?: string;
    /** The title of the phone sheet: the field's own label. */
    label?: string;
    disabled?: boolean;
    className?: string;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
};

const DEFAULT_EMPTY_LABEL = '— اختر —';

const emptyLabelOf = (props: Props): string | null =>
    props.emptyLabel === undefined ? DEFAULT_EMPTY_LABEL : props.emptyLabel;

const TRIGGER_CLASS =
    'flex h-11 w-full min-w-0 items-center justify-between gap-2 rounded-md border border-input bg-transparent px-3 text-start text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm';

type Shown = {
    /** The text of a chosen value, or of one that is not among the options; '' when nothing is chosen. */
    closed: string;
    /** What stands in for a missing choice. */
    placeholder: string;
};

function shownText(props: Props, selected: ComboboxOption | undefined): Shown {
    const placeholder =
        props.disabled && props.disabledLabel
            ? props.disabledLabel
            : (props.emptyLabel ?? DEFAULT_EMPTY_LABEL);

    if (selected) {
        return { closed: selected.label, placeholder };
    }

    return {
        closed: props.value === '' ? '' : UNAVAILABLE_LABEL,
        placeholder,
    };
}

/**
 * Radix closes a dialog or sheet on Escape from a capture listener on the document, which runs
 * before any React handler. A capture listener on the window runs earlier still, so Escape
 * closes only the open list.
 */
function useCloseOnEscape(open: boolean, close: () => void) {
    useEffect(() => {
        if (!open) {
            return;
        }

        const onKey = (event: globalThis.KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close();
            }
        };

        window.addEventListener('keydown', onKey, true);

        return () => window.removeEventListener('keydown', onKey, true);
    }, [open, close]);
}

function useComboboxState(props: Props) {
    const selected = props.options.find(
        (option) => option.value === props.value,
    );
    const box = useListbox({
        options: props.options,
        emptyLabel: emptyLabelOf(props),
        value: props.value,
    });
    const [open, setOpen] = useState(false);
    const choose = (item: ComboboxOption | undefined) => {
        if (item) {
            props.onValueChange(item.value);
        }

        setOpen(false);
    };

    return { box, open, setOpen, choose, shown: shownText(props, selected) };
}

/** Room the list needs: its max height (15rem) plus the gap. */
const LIST_SPACE = 256;

function scrollParent(node: HTMLElement | null): HTMLElement | null {
    for (let el = node?.parentElement; el; el = el.parentElement) {
        if (/(auto|scroll)/.test(getComputedStyle(el).overflowY)) {
            return el;
        }
    }

    return null;
}

/** Opens the list upward when a scrolling container (a dialog body) leaves too little room below. */
function useOpensUpward(open: boolean) {
    const anchor = useRef<HTMLDivElement>(null);
    const [upward, setUpward] = useState(false);

    useLayoutEffect(() => {
        if (!open || !anchor.current) {
            return;
        }

        const field = anchor.current.getBoundingClientRect();
        const bounds = scrollParent(anchor.current)?.getBoundingClientRect();
        const below = (bounds?.bottom ?? window.innerHeight) - field.bottom;
        const above = field.top - (bounds?.top ?? 0);

        setUpward(below < LIST_SPACE && above > below);
    }, [open]);

    return { anchor, upward };
}

function DesktopCombobox(props: Props) {
    const { id, name, value, disabled, className } = props;
    const { box, open, setOpen, choose, shown } = useComboboxState(props);
    const close = useCallback(() => setOpen(false), [setOpen]);
    const { anchor, upward } = useOpensUpward(open);
    const activeId = box.activeId;

    useCloseOnEscape(open, close);

    useEffect(() => {
        if (open) {
            document
                .getElementById(activeId)
                ?.scrollIntoView({ block: 'nearest' });
        }
    }, [open, activeId]);

    const show = () => {
        box.reset();
        setOpen(true);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (!open && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            show();
        } else if (open && box.navigate(event.key)) {
            event.preventDefault();
        } else if (event.key === 'Enter' && open) {
            event.preventDefault();
            choose(box.listing.items[box.active]);
        } else if (event.key === 'Tab') {
            close();
        }
    };

    return (
        <div className="relative" ref={anchor}>
            <Input
                id={id}
                role="combobox"
                aria-haspopup="listbox"
                aria-expanded={open}
                aria-controls={box.listId}
                aria-autocomplete="list"
                aria-activedescendant={open ? activeId : undefined}
                aria-invalid={props['aria-invalid']}
                aria-describedby={props['aria-describedby']}
                autoComplete="off"
                disabled={disabled}
                value={open ? box.query : shown.closed}
                placeholder={shown.closed || shown.placeholder}
                className={cn('pe-9', className)}
                onFocus={show}
                onClick={() => !open && show()}
                onBlur={close}
                onKeyDown={onKeyDown}
                onChange={(event) => {
                    box.search(event.target.value);
                    setOpen(true);
                }}
            />
            <ChevronsUpDown
                aria-hidden
                className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
            />
            {name && <input type="hidden" name={name} value={value} />}
            {open && (
                <div
                    className={cn(
                        'absolute inset-x-0 z-50 rounded-md border bg-popover text-popover-foreground shadow-md',
                        upward ? 'bottom-full mb-1' : 'mt-1',
                    )}
                >
                    <OptionList
                        box={box}
                        value={value}
                        onChoose={choose}
                        className="max-h-60 p-1"
                    />
                </div>
            )}
        </div>
    );
}

/** On a phone the list opens as a sheet at the top, so the keyboard never covers it. */
function MobileCombobox(props: Props) {
    const { id, name, value, disabled, className } = props;
    const { box, open, setOpen, choose, shown } = useComboboxState(props);

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (box.navigate(event.key)) {
            event.preventDefault();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            choose(box.listing.items[box.active]);
        }
    };

    return (
        <>
            <button
                id={id}
                type="button"
                role="combobox"
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-controls={box.listId}
                aria-invalid={props['aria-invalid']}
                aria-describedby={props['aria-describedby']}
                disabled={disabled}
                className={cn(TRIGGER_CLASS, className)}
                onClick={() => {
                    box.reset();
                    setOpen(true);
                }}
            >
                <span
                    className={cn(
                        'truncate',
                        shown.closed === '' && 'text-muted-foreground',
                    )}
                >
                    {shown.closed || shown.placeholder}
                </span>
                <ChevronsUpDown
                    aria-hidden
                    className="size-4 shrink-0 text-muted-foreground"
                />
            </button>
            {name && <input type="hidden" name={name} value={value} />}
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent side="top" className="max-h-[80dvh]">
                    <SheetHeader>
                        <SheetTitle>{props.label ?? 'اختر'}</SheetTitle>
                        <SheetDescription className="sr-only">
                            اكتب للبحث ثم اختر من القائمة.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="flex min-h-0 flex-col gap-2 px-4 pb-4">
                        <Input
                            type="search"
                            aria-label="بحث في الخيارات"
                            aria-controls={box.listId}
                            aria-activedescendant={box.activeId}
                            autoComplete="off"
                            placeholder="ابحث"
                            value={box.query}
                            onChange={(event) => box.search(event.target.value)}
                            onKeyDown={onKeyDown}
                        />
                        <OptionList
                            box={box}
                            value={value}
                            onChoose={choose}
                            className="max-h-[50dvh]"
                        />
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}

/**
 * A searchable select for long lists (about 600 org tasks, 100 regions), built on the
 * accessible combobox + listbox pattern: arrow keys, Home/End, Enter, Escape, no new dependency.
 * On a phone it opens as a sheet.
 */
export function Combobox(props: Props) {
    const isMobile = useIsMobile();

    return isMobile ? (
        <MobileCombobox {...props} />
    ) : (
        <DesktopCombobox {...props} />
    );
}
