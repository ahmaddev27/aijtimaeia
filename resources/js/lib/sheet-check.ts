import { normalizeArabic } from '@/lib/arabic-normalizer';
import { xsrfToken } from '@/lib/case-study';
import { firstMessages, PreviewError } from '@/lib/case-study-import';
import { toWesternDigits } from '@/lib/format';
import type { Currency } from '@/lib/format';
import { check as checkRoute } from '@/routes/sheet-check';

export const COLUMN_ROLES = [
    'name',
    'id',
    'governorate',
    'amount',
    'currency',
    'date',
] as const;

export type ColumnRole = (typeof COLUMN_ROLES)[number];

/** The value of a role that the user switched off. */
export const NO_COLUMN = -1;

export type SheetStatus = 'received' | 'not_received' | 'review' | 'not_found';

export type SheetInfo = { index: number; name: string; visible: boolean };

export type SheetColumn = {
    index: number;
    letter: string;
    header: string | null;
    samples: string[];
};

export type SheetColumns<R extends string = ColumnRole> = {
    header_row: number | null;
    list: SheetColumn[];
    chosen: Record<R, number | null>;
};

export type SheetSummary = {
    rows: number;
    people: number;
    received: number;
    not_received: number;
    review: number;
    not_found: number;
    duplicates: number;
    amount_differs: number;
    date_differs: number;
    ignored: number;
};

export type IgnoredRow = { row: number; text: string };

export type SheetPerson = {
    ref: string;
    source: 'registry' | 'external';
    id: number | null;
    name: string;
    national_id: string | null;
    governorate: string | null;
};

export type SheetNote = { key: string; label: string; detail: string | null };

export type SheetReceipt = {
    type: 'study' | 'external';
    type_label: string;
    id: number;
    number: string;
    date: string | null;
    amount: string | null;
    currency: Currency | null;
};

export type SheetCandidate = {
    ref: string;
    name: string;
    national_id: string | null;
    governorate: string | null;
    relation: string;
    relation_label: string;
    /** Null: there is a payment that this user may not see. */
    received: boolean | null;
    count: number;
    last_date: string | null;
};

export type SheetCheckRow = {
    row: number;
    serial: string | null;
    file_name: string | null;
    file_id: string | null;
    file_amount: string | null;
    file_currency: Currency | null;
    file_date: string | null;
    status: SheetStatus;
    status_label: string;
    reason: string | null;
    reason_label: string | null;
    person: SheetPerson | null;
    matched_by: 'id' | 'name' | 'choice' | null;
    notes: SheetNote[];
    receipts: SheetReceipt[];
    candidates: SheetCandidate[];
    more_candidates: number;
    choice: string | null;
    choice_token: string | null;
    duplicate_of: number | null;
    duplicate_rows: number[];
};

export type SheetCheckResponse = {
    file_sha256: string;
    sheets: SheetInfo[];
    sheet: number;
    other_sheets: string[];
    columns: SheetColumns;
    needs_columns: boolean;
    summary: SheetSummary;
    ignored: IgnoredRow[];
    rows: SheetCheckRow[];
};

/** The person the user picked for a row, with the token of the list it was picked from. */
export type SheetChoice = { ref: string; token: string };

/** By Excel row number. */
export type SheetChoices = Record<number, SheetChoice>;

/** The worksheet and the columns set by hand; what is absent is found by the server. */
export type SheetSetup<R extends string = ColumnRole> = {
    sheet?: number;
    columns: Partial<Record<R, number>>;
};

export type SheetRequest = {
    file: File;
    setup: SheetSetup;
    choices: SheetChoices;
    fileSha256?: string;
};

export function appendSheetSetup<R extends string>(
    data: FormData,
    setup: SheetSetup<R>,
    roles: readonly R[],
): void {
    if (setup.sheet !== undefined) {
        data.append('sheet', String(setup.sheet));
    }

    roles.forEach((role) => {
        const column = setup.columns[role];

        if (column !== undefined) {
            data.append(`${role}_column`, String(column));
        }
    });
}

export function buildSheetForm({
    file,
    setup,
    choices,
    fileSha256,
}: SheetRequest): FormData {
    const data = new FormData();
    data.append('file', file);
    appendSheetSetup(data, setup, COLUMN_ROLES);

    if (Object.keys(choices).length > 0) {
        data.append('choices', JSON.stringify(choices));
    }

    if (fileSha256 !== undefined) {
        data.append('file_sha256', fileSha256);
    }

    return data;
}

/** Sends the file to be checked. Nothing is stored by the server, and the answer is never cached. */
export async function checkSheet(form: FormData): Promise<SheetCheckResponse> {
    const response = await fetch(checkRoute.url(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: form,
    });

    return readAnswer<SheetCheckResponse>(response);
}

/** The JSON of a request made outside Inertia; a refusal is thrown with its status and its field messages. */
export async function readAnswer<T>(response: Response): Promise<T> {
    // A lost session is answered with a redirect to the login page, which fetch follows.
    if (response.redirected) {
        throw new PreviewError(401, {});
    }

    if (response.status === 422) {
        throw new PreviewError(422, firstMessages(await response.json()));
    }

    if (!response.ok) {
        throw new PreviewError(response.status, {});
    }

    return response.json();
}

export function tooLargeMessage(maxBytes: number): string {
    return `الملف أكبر من ${Math.floor(maxBytes / (1024 * 1024))} ميغابايت.`;
}

/** What is wrong with the chosen file before it is sent, or null. */
export function fileProblem(
    file: File | null,
    maxBytes: number,
): string | null {
    if (file === null) {
        return 'اختر ملف Excel.';
    }

    if (!file.name.toLowerCase().endsWith('.xlsx')) {
        return 'يجب أن يكون الملف بصيغة xlsx.';
    }

    return file.size > maxBytes ? tooLargeMessage(maxBytes) : null;
}

/** A browser refuses to send a file that changed on disk, which looks the same as a lost connection. */
export const UNSENT_FILE_MESSAGE =
    'تعذّر الاتصال بالخادم أو قراءة الملف. اختر الملف من جديد ثم حاول مرة أخرى.';

/** The message of a failed check that is not about one field. A thrown value without a status never reached the server. */
export function sheetErrorMessage(error: unknown, maxBytes: number): string {
    if (!(error instanceof PreviewError)) {
        return UNSENT_FILE_MESSAGE;
    }

    if ([401, 419, 423].includes(error.status)) {
        return 'انتهت جلستك. سجّل الدخول في تبويب جديد ثم أعد المحاولة.';
    }

    if (error.status === 413) {
        return tooLargeMessage(maxBytes);
    }

    return error.status === 429
        ? 'محاولات كثيرة. انتظر دقيقة ثم حاول مرة أخرى.'
        : 'تعذّر فحص الملف، حاول مرة أخرى.';
}

export type ResultTab = 'all' | SheetStatus | 'duplicates';

export const RESULT_TABS: { key: ResultTab; label: string }[] = [
    { key: 'all', label: 'الكل' },
    { key: 'received', label: 'استلم' },
    { key: 'not_received', label: 'لم يستلم' },
    { key: 'review', label: 'يحتاج تأكيد' },
    { key: 'not_found', label: 'غير موجود' },
    { key: 'duplicates', label: 'مكرر' },
];

export function tabCount(summary: SheetSummary, tab: ResultTab): number {
    return tab === 'all' ? summary.rows : summary[tab];
}

/** A repeated person is counted once, under «مكرر», never under the status. */
function inTab(row: SheetCheckRow, tab: ResultTab): boolean {
    if (tab === 'all') {
        return true;
    }

    if (tab === 'duplicates') {
        return row.duplicate_of !== null;
    }

    return row.duplicate_of === null && row.status === tab;
}

/** A row with its searchable text, built once so that typing stays fast with thousands of rows. */
export type IndexedRow = { row: SheetCheckRow; names: string; ids: string };

export function indexRows(rows: SheetCheckRow[]): IndexedRow[] {
    return rows.map((row) => {
        const people = [row.person, ...row.candidates];
        const names = [row.file_name, ...people.map((person) => person?.name)];
        const ids = [
            row.file_id,
            ...people.map((person) => person?.national_id),
        ];

        return {
            row,
            names: names.map((name) => normalizeArabic(name)).join('\n'),
            ids: toWesternDigits(ids.filter(Boolean).join('\n')),
        };
    });
}

/** Digits are looked for in the IDs, anything else in the names. */
export function filterRows(
    indexed: IndexedRow[],
    tab: ResultTab,
    query: string,
): SheetCheckRow[] {
    const digits = toWesternDigits(query).replace(/\s/g, '');
    const byId = /^\d+$/.test(digits);
    const needle = byId ? digits : normalizeArabic(query);

    return indexed
        .filter(
            (entry) =>
                inTab(entry.row, tab) &&
                (needle === '' ||
                    (byId ? entry.ids : entry.names).includes(needle)),
        )
        .map((entry) => entry.row);
}

/** How many rows have a choice that the shown result does not reflect yet. */
export function pendingChoices(
    choices: SheetChoices,
    applied: SheetChoices,
): number {
    const rows = new Set([...Object.keys(choices), ...Object.keys(applied)]);

    return [...rows].filter(
        (row) => choices[Number(row)]?.ref !== applied[Number(row)]?.ref,
    ).length;
}

/** The choices without the given Excel rows. */
export function withoutRows(
    choices: SheetChoices,
    rows: number[],
): SheetChoices {
    const gone = new Set(rows.map(String));

    return Object.fromEntries(
        Object.entries(choices).filter(([row]) => !gone.has(row)),
    );
}

/** The rows whose choice the server refused as out of date. */
export function staleRows(rows: SheetCheckRow[]): number[] {
    return rows
        .filter((row) => row.notes.some((note) => note.key === 'choice_stale'))
        .map((row) => row.row);
}
