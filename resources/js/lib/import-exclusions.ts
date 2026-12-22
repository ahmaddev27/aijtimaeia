import type { ImportIssue } from '@/lib/case-study-import';
import type { Corrections } from '@/lib/import-corrections';

/** The Excel row numbers the user left out of the import, ascending and without repeats. Held in the page only. */
export type Exclusions = number[];

export function hasExclusions(excluded: Exclusions): boolean {
    return excluded.length > 0;
}

/** The rows with one more left out. */
export function excludeRow(excluded: Exclusions, row: number): Exclusions {
    return [...new Set([...excluded, row])].sort((a, b) => a - b);
}

/** The rows with one brought back into the import. */
export function restoreRow(excluded: Exclusions, row: number): Exclusions {
    return excluded.filter((number) => number !== row);
}

/** Two lists that would make the server leave out the same rows. */
export function sameExclusions(a: Exclusions, b: Exclusions): boolean {
    return JSON.stringify(a) === JSON.stringify(b);
}

/** The issues of the rows that are still in the import; the rows left out move to their own list. */
export function withoutExcluded(
    issues: ImportIssue[],
    excluded: Exclusions,
): ImportIssue[] {
    return issues.filter((issue) => !excluded.includes(issue.row));
}

/** One issue per row, the first of each, which is where the button to leave the row out sits. */
export function firstOfEachRow(issues: ImportIssue[]): Set<ImportIssue> {
    const seen = new Set<number>();

    return new Set(
        issues.filter((issue) => {
            const first = !seen.has(issue.row);

            seen.add(issue.row);

            return first;
        }),
    );
}

/** The typed fixes of the rows that are still in: what the user typed for a row left out is ignored, and kept for a restore. */
export function correctionsWithoutExcluded(
    corrections: Corrections,
    excluded: Exclusions,
): Corrections {
    return Object.fromEntries(
        Object.entries(corrections).filter(
            ([row]) => !excluded.includes(Number(row)),
        ),
    );
}

/**
 * The excluded rows as ONE field holding JSON, or nothing for none, the way the corrections go: a field per row
 * would run into PHP's max_input_vars.
 */
export function exclusionsField(
    excluded: Exclusions,
): { excluded_rows: string } | Record<string, never> {
    return hasExclusions(excluded)
        ? { excluded_rows: JSON.stringify(excluded) }
        : {};
}

/** Adds the excluded rows to a multipart request as the one `excluded_rows` field; add it after the other fields. */
export function appendExclusions(data: FormData, excluded: Exclusions): void {
    Object.entries(exclusionsField(excluded)).forEach(([name, value]) =>
        data.append(name, value),
    );
}

/** What the result says about the rows left out: how many and which, or nothing when none were. */
export function excludedNote(rows: number[] | undefined): string | null {
    return rows === undefined || rows.length === 0
        ? null
        : `استُثني ${rows.length} صف: ${rows.join('، ')}. لا تُستورد هذه الصفوف من هذا الملف مرة ثانية، فضعها في ملف جديد.`;
}

/** The message of a check the server refused over the corrections or the excluded rows sent with it, if it is one. */
export function refusedFixes(fields: Record<string, string>): string | null {
    return fields.corrections ?? fields.excluded_rows ?? null;
}
