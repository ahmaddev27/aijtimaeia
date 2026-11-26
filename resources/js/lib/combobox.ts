export type ComboboxOption = { value: string; label: string };

/** More results than this are cut off, and the user is told to type to narrow them. */
export const MAX_VISIBLE = 100;

/** Lower-cases, drops diacritics and tatweel, and unifies the Arabic letter variants. */
export function normalizeSearch(text: string): string {
    return text
        .toLowerCase()
        .replace(/[ً-ٰٟـ]/g, '')
        .replace(/[إأآٱ]/g, 'ا')
        .replace(/ى/g, 'ي')
        .replace(/ة/g, 'ه')
        .replace(/\s+/g, ' ')
        .trim();
}

/** Options whose label contains the query; prefix matches come first. */
export function filterOptions(
    options: ComboboxOption[],
    query: string,
): ComboboxOption[] {
    const needle = normalizeSearch(query);

    if (needle === '') {
        return options;
    }

    const starts: ComboboxOption[] = [];
    const contains: ComboboxOption[] = [];

    for (const option of options) {
        const label = normalizeSearch(option.label);

        if (label.startsWith(needle)) {
            starts.push(option);
        } else if (label.includes(needle)) {
            contains.push(option);
        }
    }

    return [...starts, ...contains];
}

/** Moves the active index by `step` without wrapping. */
export function moveActive(
    current: number,
    step: number,
    count: number,
): number {
    return Math.min(Math.max(current + step, 0), Math.max(count - 1, 0));
}
