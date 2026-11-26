import { useId, useMemo, useState } from 'react';
import {
    buildListing,
    nextActive,
    NO_RESULTS_LABEL,
    resultsAnnouncement,
    truncationNotice,
} from '@/lib/combobox';
import type { ComboboxOption, Listing } from '@/lib/combobox';
import { cn } from '@/lib/utils';

type ListboxOptions = {
    options: ComboboxOption[];
    emptyLabel: string | null;
    value: string;
};

export type Listbox = {
    listId: string;
    query: string;
    active: number;
    listing: Listing;
    activeId: string;
    setActive: (index: number) => void;
    /** Starts a fresh search with the chosen row active. */
    reset: () => void;
    search: (query: string) => void;
    /** Moves the active row for a navigation key; false when the key is not one. */
    navigate: (key: string) => boolean;
};

/** The search text, the filtered rows and the active row, shared by the desktop and phone lists. */
export function useListbox({
    options,
    emptyLabel,
    value,
}: ListboxOptions): Listbox {
    const listId = useId();
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const listing = useMemo(
        () => buildListing(options, query, emptyLabel),
        [options, query, emptyLabel],
    );

    const reset = () => {
        const chosen = buildListing(options, '', emptyLabel).items.findIndex(
            (item) => item.value === value,
        );

        setQuery('');
        setActive(Math.max(chosen, 0));
    };

    const search = (next: string) => {
        setQuery(next);
        setActive(0);
    };

    const navigate = (key: string) => {
        const next = nextActive(key, active, listing.items.length);

        if (next !== null) {
            setActive(next);
        }

        return next !== null;
    };

    return {
        listId,
        query,
        active,
        listing,
        activeId: `${listId}-${active}`,
        setActive,
        reset,
        search,
        navigate,
    };
}

type ListProps = {
    box: Listbox;
    value: string;
    onChoose: (item: ComboboxOption) => void;
    /** Classes of the scrolling list. */
    className?: string;
};

/** The rows, the «showing the first 100» notice and the spoken result count. */
export function OptionList({ box, value, onChoose, className }: ListProps) {
    const { listing, listId, active } = box;
    const notice = truncationNotice(listing.total);

    return (
        <>
            <ul
                id={listId}
                role="listbox"
                className={cn('overflow-y-auto', className)}
            >
                {listing.items.length === 0 && (
                    <li
                        role="presentation"
                        className="px-2 py-2 text-sm text-muted-foreground"
                    >
                        {NO_RESULTS_LABEL}
                    </li>
                )}
                {listing.items.map((item, index) => (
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
                        onMouseEnter={() => box.setActive(index)}
                        onClick={() => onChoose(item)}
                    >
                        {item.label}
                    </li>
                ))}
            </ul>
            {notice && (
                <p className="border-t px-2 py-2 text-xs text-muted-foreground">
                    {notice}
                </p>
            )}
            <p className="sr-only" role="status" aria-live="polite">
                {resultsAnnouncement(listing.total)}
            </p>
        </>
    );
}
