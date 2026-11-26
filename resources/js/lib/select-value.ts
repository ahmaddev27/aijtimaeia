import type { ComboboxOption } from '@/lib/combobox';

/** A list longer than this is searched in a Combobox; a shorter one is a plain Select. */
export const SHORT_LIST_MAX = 7;

/** Radix Select refuses an empty value, so «no selection» travels as this one inside the Select. */
export const NO_SELECTION = '__none__';

/** A form or filter value as the string a dropdown holds; null and undefined are «no selection». */
export function toSelectValue(
    value: string | number | null | undefined,
): string {
    return value === null || value === undefined ? '' : String(value);
}

/** What a dropdown reports back, as the string or null the page keeps. */
export function fromSelectValue(value: string): string | null {
    return value === '' ? null : value;
}

/** Same, for a column that holds an id. */
export function fromSelectId(value: string): number | null {
    return value === '' ? null : Number(value);
}

/** Rows with an id and a name as dropdown options. */
export function toOptions(
    items: { id: number; name: string }[],
): ComboboxOption[] {
    return items.map((item) => ({ value: String(item.id), label: item.name }));
}
