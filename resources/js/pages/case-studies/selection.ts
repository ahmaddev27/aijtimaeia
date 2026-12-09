/** The most studies one correspondence takes; the server refuses more (CorrespondenceService::MAX_STUDIES). */
export const MAX_SELECTED = 100;

export type SelectableRow = {
    id: number;
    number: string;
    governorate_id: number | null;
    governorate: string | null;
    currency: string | null;
    currency_label: string | null;
    status: { value: string; label: string };
    correspondence_numbers?: string[];
};

/** Only a disbursed study with a governorate and a currency can join a correspondence (decision of 2026-12-09). */
export function isDisbursed(row: SelectableRow): boolean {
    return row.status.value === 'disbursed';
}

function hasScope(row: SelectableRow): boolean {
    return row.governorate_id !== null && row.currency !== null;
}

/**
 * Why a row cannot be ticked now, or null when it can. The first ticked study fixes the governorate and the currency
 * for the rest; a ticked row can always be unticked.
 */
export function blockedReason(
    row: SelectableRow,
    chosen: SelectableRow[],
): string | null {
    if (chosen.some((other) => other.id === row.id)) {
        return null;
    }

    if (!hasScope(row)) {
        return 'لا محافظة أو عملة لهذه الدراسة';
    }

    if (chosen.length === 0) {
        return null;
    }

    const first = chosen[0];

    if (chosen.length >= MAX_SELECTED) {
        return `الحد الأقصى ${MAX_SELECTED} دراسة في المراسلة`;
    }

    if (row.governorate_id !== first.governorate_id) {
        return `محافظة غير ${first.governorate ?? 'المحافظة المختارة'}`;
    }

    if (row.currency !== first.currency) {
        return `عملة غير ${first.currency_label ?? 'العملة المختارة'}`;
    }

    return null;
}

function contains(list: SelectableRow[], id: number): boolean {
    return list.some((row) => row.id === id);
}

/** The ticked rows, or else the first row that could be ticked: what the others must match. */
function scopeOf(
    rows: SelectableRow[],
    chosen: SelectableRow[],
): SelectableRow[] {
    if (chosen.length > 0) {
        return chosen;
    }

    const first = rows.find((row) => isDisbursed(row) && hasScope(row));

    return first === undefined ? [] : [first];
}

/** The rows of a page that «تحديد الكل» would tick: disbursed, matching the scope, in the room that is left. */
export function pickablePageRows(
    rows: SelectableRow[],
    chosen: SelectableRow[],
): SelectableRow[] {
    const scope = scopeOf(rows, chosen);

    return rows
        .filter(
            (row) =>
                isDisbursed(row) &&
                !contains(chosen, row.id) &&
                blockedReason(row, scope) === null,
        )
        .slice(0, MAX_SELECTED - chosen.length);
}

/** The ticked rows after «تحديد الكل» is switched on or off for this page. */
export function togglePageSelection(
    rows: SelectableRow[],
    chosen: SelectableRow[],
    checked: boolean,
): SelectableRow[] {
    if (!checked) {
        return chosen.filter((other) => !contains(rows, other.id));
    }

    return [...chosen, ...pickablePageRows(rows, chosen)];
}

/** The header box is on when every row this page could add is already ticked, and there is one ticked here. */
export function pageFullyChosen(
    rows: SelectableRow[],
    chosen: SelectableRow[],
): boolean {
    const here = rows.some((row) => contains(chosen, row.id));

    return here && pickablePageRows(rows, chosen).length === 0;
}

const NOT_A_FILTER = ['page', 'per_page', 'sort', 'dir'];

/** A key that changes with the filters only (not the page, the page size or the sort): a new key clears the selection. */
export function filterScopeKey(
    filters: Record<string, string | number>,
): string {
    return JSON.stringify(
        Object.entries(filters)
            .filter(([key]) => !NOT_A_FILTER.includes(key))
            .sort(([left], [right]) => left.localeCompare(right)),
    );
}
