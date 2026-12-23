/** The most studies one letter or one bulk delete takes; the server refuses more (CorrespondenceService::MAX_STUDIES). */
export const MAX_SELECTED = 200;

export type SelectableRow = {
    id: number;
    number: string;
    governorate_id: number | null;
    governorate: string | null;
    currency: string | null;
    currency_label: string | null;
    amount?: string | null;
    status: { value: string; label: string };
    /** The study's current letter: one letter per study, so a row with one is printed, never lettered again. */
    correspondence?: StudyLetter | null;
};

export type StudyLetter = { id: number; number: string };

/** What the user may do with a ticked study: send a letter, delete it, and delete one that is disbursed. */
export type SelectionRights = {
    letter: boolean;
    delete: boolean;
    deleteDisbursed: boolean;
};

export function isDisbursed(row: SelectableRow): boolean {
    return row.status.value === 'disbursed';
}

/**
 * Why one study cannot get a letter on its own, or null: only a disbursed study with a currency and no letter yet can
 * (decision of 2026-12-09). Its governorate does not matter: a group letter may mix governorates (2026-12-22).
 */
export function letterBlockedReason(row: SelectableRow): string | null {
    if (row.currency === null) {
        return 'لا عملة لهذه الدراسة';
    }

    return row.correspondence
        ? `لها مراسلة رقم ${row.correspondence.number}`
        : null;
}

function canSendLetter(row: SelectableRow, rights: SelectionRights): boolean {
    return (
        rights.letter && isDisbursed(row) && letterBlockedReason(row) === null
    );
}

/** The delete rule of the server (CaseStudyPolicy::delete): a disbursed study also needs the permission to revert. */
function canDelete(row: SelectableRow, rights: SelectionRights): boolean {
    return isDisbursed(row) ? rights.deleteDisbursed : rights.delete;
}

/** A row can be ticked when the user may send a letter for it or delete it. */
export function isTickable(
    row: SelectableRow,
    rights: SelectionRights,
): boolean {
    return canSendLetter(row, rights) || canDelete(row, rights);
}

/** Why a row cannot be ticked now, or null when it can. A ticked row can always be unticked. */
export function blockedReason(
    row: SelectableRow,
    chosen: SelectableRow[],
    rights: SelectionRights,
): string | null {
    if (contains(chosen, row.id)) {
        return null;
    }

    if (!isTickable(row, rights)) {
        return null;
    }

    return chosen.length >= MAX_SELECTED
        ? `الحد الأقصى ${MAX_SELECTED} دراسة في المرة الواحدة`
        : null;
}

function contains(list: SelectableRow[], id: number): boolean {
    return list.some((row) => row.id === id);
}

/**
 * Why «إرسال مراسلة» is off for these ticked studies, or null when a letter can be made: every one must be a
 * disbursed study with no letter yet, and all in one currency (the letter has one total). Governorates may differ.
 */
export function sendBlockedReason(chosen: SelectableRow[]): string | null {
    if (chosen.some((row) => !isDisbursed(row))) {
        return 'المراسلة للدراسات «تم الصرف» فقط؛ ألغِ تحديد غيرها.';
    }

    const lettered = chosen.find((row) => row.correspondence);

    if (lettered?.correspondence) {
        return `للدراسة ${lettered.number} مراسلة رقم ${lettered.correspondence.number}؛ ألغِ تحديدها.`;
    }

    if (chosen.some((row) => row.currency === null)) {
        return 'لدراسة محددة لا عملة؛ ألغِ تحديدها.';
    }

    return new Set(chosen.map((row) => row.currency)).size > 1
        ? 'العملات مختلفة؛ لا تُجمع عملتان في مراسلة واحدة.'
        : null;
}

/** The rows of a page that «تحديد الكل» would tick: the tickable ones not ticked yet, in the room that is left. */
export function pickablePageRows<T extends SelectableRow>(
    rows: T[],
    chosen: T[],
    rights: SelectionRights,
): T[] {
    return rows
        .filter((row) => !contains(chosen, row.id) && isTickable(row, rights))
        .slice(0, Math.max(0, MAX_SELECTED - chosen.length));
}

/** The ticked rows after «تحديد الكل» is switched on or off for this page. */
export function togglePageSelection<T extends SelectableRow>(
    rows: T[],
    chosen: T[],
    checked: boolean,
    rights: SelectionRights,
): T[] {
    if (!checked) {
        return chosen.filter((other) => !contains(rows, other.id));
    }

    return [...chosen, ...pickablePageRows(rows, chosen, rights)];
}

/** The header box is on when every row this page could add is already ticked, and there is one ticked here. */
export function pageFullyChosen(
    rows: SelectableRow[],
    chosen: SelectableRow[],
    rights: SelectionRights,
): boolean {
    const here = rows.some((row) => contains(chosen, row.id));

    return here && pickablePageRows(rows, chosen, rights).length === 0;
}

/** What a bulk delete tells the user first: how many, and how many of them were paid, with the total per currency. */
export type DeleteSummary = {
    count: number;
    disbursed: number;
    /** The amounts of the disbursed ones, summed per currency (never across currencies). */
    totals: { currency: string; amount: string }[];
    /** How many different letters the paid ones hold: the letters a delete takes with it, if all their studies go. */
    letters: number;
};

/** Sums to two decimals; a bulk delete holds at most 200 studies, so floats stay exact enough once rounded to cents. */
export function summarizeDelete(chosen: SelectableRow[]): DeleteSummary {
    const paid = chosen.filter(isDisbursed);
    const cents = new Map<string, number>();

    for (const row of paid) {
        const label = row.currency_label ?? '';
        cents.set(
            label,
            (cents.get(label) ?? 0) + Math.round(Number(row.amount ?? 0) * 100),
        );
    }

    const letters = new Set(
        paid.flatMap((row) =>
            row.correspondence ? [row.correspondence.id] : [],
        ),
    );

    return {
        count: chosen.length,
        disbursed: paid.length,
        letters: letters.size,
        totals: [...cents.entries()].map(([currency, total]) => ({
            currency,
            amount: (total / 100).toFixed(2),
        })),
    };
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
