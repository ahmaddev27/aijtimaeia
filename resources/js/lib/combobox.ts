import { normalizeArabic } from '@/lib/arabic-normalizer';
import { formatNumber } from '@/lib/format';

export type ComboboxOption = { value: string; label: string };

/** More results than this are cut off, and a notice tells the user to type to narrow them. */
export const MAX_VISIBLE = 100;

/** How far PageUp and PageDown move the active row. */
export const PAGE_STEP = 10;

export const NO_RESULTS_LABEL = 'لا نتائج مطابقة';

/** Shown when the value (say, from the address) is not among the options. */
export const UNAVAILABLE_LABEL = 'قيمة غير متاحة';

export type Listing = {
    /** The rows to draw: the empty choice first when nothing is typed, at most MAX_VISIBLE matches. */
    items: ComboboxOption[];
    /** How many options match the query, before the cut. */
    total: number;
};

/** Options whose label contains the query; prefix matches come first. */
export function filterOptions(
    options: ComboboxOption[],
    query: string,
): ComboboxOption[] {
    const needle = normalizeArabic(query);

    if (needle === '') {
        return options;
    }

    const starts: ComboboxOption[] = [];
    const contains: ComboboxOption[] = [];

    for (const option of options) {
        const label = normalizeArabic(option.label);

        if (label.startsWith(needle)) {
            starts.push(option);
        } else if (label.includes(needle)) {
            contains.push(option);
        }
    }

    return [...starts, ...contains];
}

export function buildListing(
    options: ComboboxOption[],
    query: string,
    emptyLabel: string | null,
): Listing {
    const found = filterOptions(options, query);
    const items = found.slice(0, MAX_VISIBLE);

    return {
        items:
            query.trim() === '' && emptyLabel !== null
                ? [{ value: '', label: emptyLabel }, ...items]
                : items,
        total: found.length,
    };
}

/** The line under a cut list, or null when every match is shown. */
export function truncationNotice(total: number): string | null {
    return total > MAX_VISIBLE
        ? `يُعرض أول ${formatNumber(MAX_VISIBLE)} من ${formatNumber(total)}، اكتب للتضييق`
        : null;
}

/** What a screen reader hears when the matches change. */
export function resultsAnnouncement(total: number): string {
    return total === 0
        ? NO_RESULTS_LABEL
        : `${formatNumber(total)} نتيجة، استخدم الأسهم للتنقل`;
}

/** Moves the active index by `step` without wrapping. */
export function moveActive(
    current: number,
    step: number,
    count: number,
): number {
    return Math.min(Math.max(current + step, 0), Math.max(count - 1, 0));
}

/** The active row after a navigation key, or null when the key is not one. */
export function nextActive(
    key: string,
    current: number,
    count: number,
): number | null {
    switch (key) {
        case 'ArrowDown':
            return moveActive(current, 1, count);
        case 'ArrowUp':
            return moveActive(current, -1, count);
        case 'PageDown':
            return moveActive(current, PAGE_STEP, count);
        case 'PageUp':
            return moveActive(current, -PAGE_STEP, count);
        case 'Home':
            return 0;
        case 'End':
            return Math.max(count - 1, 0);
        default:
            return null;
    }
}
