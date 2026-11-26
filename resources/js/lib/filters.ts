/** Keys that shape the list without narrowing it, so they never count as a filter. */
const LIST_KEYS = ['page', 'per_page', 'sort', 'dir'] as const;

function isSet(value: unknown): boolean {
    if (Array.isArray(value)) {
        return value.length > 0;
    }

    return value !== undefined && value !== null && value !== '';
}

/** How many filters narrow the list: the keys that carry a value, minus paging and sorting. */
export function countActiveFilters(
    values: Record<string, unknown>,
    ignore: readonly string[] = LIST_KEYS,
): number {
    return Object.entries(values).filter(
        ([key, value]) => !ignore.includes(key) && isSet(value),
    ).length;
}

/** The query that keeps today's sorting and page size but drops every filter. */
export function clearedQuery(
    values: Record<string, string | number | undefined>,
    keep: readonly string[] = ['sort', 'dir', 'per_page'],
): Record<string, string | number> {
    return Object.fromEntries(
        Object.entries(values).filter(
            (entry): entry is [string, string | number] =>
                keep.includes(entry[0]) && isSet(entry[1]),
        ),
    );
}
