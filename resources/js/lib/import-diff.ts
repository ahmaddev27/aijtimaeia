export type ImportChoice = 'ours' | 'file' | 'skip';

export type DiffKind = 'missing' | 'name' | 'other';

export type DiffField = {
    field: string;
    label: string;
    ours: string | null;
    file: string | null;
};

/** One Excel row that differs from the registry, as the check reports it. */
export type DiffRow = {
    row: number;
    kind: DiffKind;
    allowed: ImportChoice[];
    fields: DiffField[];
    /** «بيانات الملف» records the study on the file's governorate and leaves the person's place alone. */
    study_governorate_only?: boolean;
};

export type ImportDiffs = {
    counts: Record<DiffKind, number>;
    rows: DiffRow[];
};

/** Excel row number => the user's choice. Held in the page only: the server never keeps it between the check and the save. */
export type Choices = Record<number, ImportChoice>;

export const KIND_LABELS: Record<DiffKind, string> = {
    missing: 'هوية غير موجودة في الهيكل',
    name: 'اسم مختلف',
    other: 'حقول أخرى مختلفة',
};

/** The words of a choice; an id outside the registry is «added» (committee) rather than taking «the file's data». */
export function choiceLabel(kind: DiffKind, choice: ImportChoice): string {
    if (choice === 'skip') {
        return 'تخطي الصف';
    }

    if (choice === 'ours') {
        return 'بياناتنا';
    }

    return kind === 'missing' ? 'إضافة كشخص جديد' : 'بيانات الملف';
}

/**
 * What the page picks before the user does: an id outside the registry is added as a new person when the import may
 * add it (the committee's behaviour since #253) and skipped otherwise; a row that differs starts on «بيانات الملف»
 * where it allows it (owner request 2026-12-22), and waits for the user where it does not.
 */
export function defaultChoices(rows: DiffRow[]): Choices {
    return Object.fromEntries(
        rows
            .filter(
                (row) => row.kind === 'missing' || row.allowed.includes('file'),
            )
            .map((row) => [
                row.row,
                row.allowed.includes('file') ? 'file' : 'skip',
            ]),
    );
}

/** The same difference: the same kind, and the same fields with the same values on both sides. */
function sameDifference(a: DiffRow, b: DiffRow): boolean {
    return (
        a.kind === b.kind &&
        JSON.stringify(a.fields) === JSON.stringify(b.fields)
    );
}

/**
 * After a re-check: the defaults for the rows that never had a choice, and the choice the user made kept for a row
 * whose difference is exactly what they chose on. A differing row whose difference changed (a fix altered what the
 * file says) must be chosen again: the default never replaces something the user chose.
 */
export function keepChoices(
    previous: Choices,
    before: DiffRow[],
    rows: DiffRow[],
): Choices {
    const kept = rows.filter((row) => {
        const seen = before.find((old) => old.row === row.row);

        return (
            seen !== undefined &&
            sameDifference(seen, row) &&
            row.allowed.includes(previous[row.row] as ImportChoice)
        );
    });

    const asked = rows.filter(
        (row) => row.kind !== 'missing' && previous[row.row] !== undefined,
    );
    const defaults = defaultChoices(rows);

    asked.forEach((row) => delete defaults[row.row]);

    return {
        ...defaults,
        ...Object.fromEntries(kept.map((row) => [row.row, previous[row.row]])),
    };
}

/**
 * «بياناتنا للصفوف المختلفة» keeps the registry as it is: the rows that differ take ours, and an unknown id keeps its current choice.
 * «بيانات الملف للكل» sets the file's values on the differing rows that allow it; the others, and the unknown ids,
 * keep their current choice. «تخطي الكل» skips every row.
 */
export function bulkChoices(
    rows: DiffRow[],
    choice: 'ours' | 'file' | 'skip',
    current: Choices = {},
): Choices {
    const fallback = defaultChoices(rows);

    return Object.fromEntries(
        rows.flatMap((row) => {
            const picked = bulkChoice(row, choice, current, fallback);

            return picked === undefined ? [] : [[row.row, picked]];
        }),
    );
}

function bulkChoice(
    row: DiffRow,
    choice: 'ours' | 'file' | 'skip',
    current: Choices,
    fallback: Choices,
): ImportChoice | undefined {
    if (choice === 'skip') {
        return 'skip';
    }

    const keeps =
        row.kind === 'missing' ||
        (choice === 'file' && !row.allowed.includes('file'));

    return keeps ? (current[row.row] ?? fallback[row.row]) : choice;
}

/** How many differing rows still wait for a choice; the save stays disabled until this is zero. */
export function unchosen(rows: DiffRow[], choices: Choices): number {
    return rows.filter((row) => {
        const choice = choices[row.row];

        return choice === undefined || !row.allowed.includes(choice);
    }).length;
}

/** How many of the file's rows are saved once the skipped ones are left out. */
export function savedRows(
    total: number,
    rows: DiffRow[],
    choices: Choices,
): number {
    return total - rows.filter((row) => choices[row.row] === 'skip').length;
}

/** The choices of the rows that differ, keyed so a multipart request carries them as `choices[row]`. */
export function choicesPayload(rows: DiffRow[], choices: Choices): Choices {
    return Object.fromEntries(
        rows.flatMap((row) =>
            choices[row.row] === undefined
                ? []
                : [[row.row, choices[row.row]]],
        ),
    );
}
