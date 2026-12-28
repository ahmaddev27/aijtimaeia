import type { ImportIssue } from '@/lib/case-study-import';

/** Excel row number => column key => the text the user typed for that cell. Held in the page only. */
export type Corrections = Record<number, Record<string, string>>;

/** A corrected cell as the check echoes it, so it stays listed once it no longer has an error. */
export type CorrectedCell = {
    row: number;
    key: string;
    column: string | null;
    value: string | null;
};

/** The values each list column accepts, by column key. */
export type AllowedLists = Record<string, string[]>;

/** The columns whose cells are numbers or phone numbers: they open the numeric keyboard on a phone. */
const NUMERIC_KEYS = [
    'national_id',
    'phone_primary',
    'amount',
    'family_size',
    'rent_amount',
];

/** Columns that use another column's list: the rent's currency is a currency. */
const LIST_OF: Record<string, string> = { rent_currency: 'currency' };

/** The sender is free text, with the committees offered as suggestions. */
const SUGGESTIONS_OF: Record<string, string> = { sender: 'committee' };

export function isNumericKey(key: string): boolean {
    return NUMERIC_KEYS.includes(key);
}

/** The values a select offers for the column, or null when the column takes free text. */
export function listFor(key: string, allowed: AllowedLists): string[] | null {
    return allowed[LIST_OF[key] ?? key] ?? null;
}

/** The suggestions of a free-text column (the committees for the sender), or an empty list. */
export function suggestionsFor(key: string, allowed: AllowedLists): string[] {
    const list = SUGGESTIONS_OF[key];

    return list === undefined ? [] : (allowed[list] ?? []);
}

export function hasCorrections(corrections: Corrections): boolean {
    return Object.keys(corrections).length > 0;
}

/** The corrections with one cell set; the typed text is kept as it is, an empty text empties the cell. */
export function withCorrection(
    corrections: Corrections,
    row: number,
    key: string,
    text: string,
): Corrections {
    return { ...corrections, [row]: { ...corrections[row], [key]: text } };
}

/** What the field of a cell shows: what the user typed, else the text the check saw. */
export function shownText(
    corrections: Corrections,
    row: number,
    key: string,
    seen: string | null | undefined,
): string {
    return corrections[row]?.[key] ?? seen ?? '';
}

/** Not a column: the id the user says is right although its check digit is not. The server reads the same key. */
export const CONFIRMED_ID = 'id_confirmed';

/** Whether the user confirmed the id the field shows now; typing another one takes the confirmation away. */
export function idConfirmed(
    corrections: Corrections,
    row: number,
    shown: string,
): boolean {
    return corrections[row]?.[CONFIRMED_ID] === shown;
}

/** Two sets of corrections that would make the server read the same cells. */
export function sameCorrections(a: Corrections, b: Corrections): boolean {
    return JSON.stringify(a) === JSON.stringify(b);
}

/** The corrected cells that no longer have an error, which would otherwise disappear from the page. */
export function correctedWithoutError(
    corrected: CorrectedCell[],
    errors: ImportIssue[],
): CorrectedCell[] {
    return corrected.filter(
        (cell) =>
            !errors.some(
                (issue) => issue.row === cell.row && issue.key === cell.key,
            ),
    );
}

/**
 * The corrections as ONE field holding JSON, or nothing for none. A field per cell would run into PHP's max_input_vars
 * together with the row choices, and PHP drops the fields past it without a word.
 */
export function correctionsField(
    corrections: Corrections,
): { corrections: string } | Record<string, never> {
    return hasCorrections(corrections)
        ? { corrections: JSON.stringify(corrections) }
        : {};
}

/** Adds the corrections to a multipart request as the one `corrections` field; add it after the other fields. */
export function appendCorrections(
    data: FormData,
    corrections: Corrections,
): void {
    Object.entries(correctionsField(corrections)).forEach(([name, value]) =>
        data.append(name, value),
    );
}

/** The same file again (name, size and last change), so what was typed for it still fits. */
export function sameFile(a: File | null, b: File | null): boolean {
    return (
        a !== null &&
        b !== null &&
        a.name === b.name &&
        a.size === b.size &&
        a.lastModified === b.lastModified
    );
}
