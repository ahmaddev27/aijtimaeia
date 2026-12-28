import { normalizeArabic } from '@/lib/arabic-normalizer';
import { xsrfToken } from '@/lib/case-study';
import { toWesternDigits } from '@/lib/format';
import { LIST_ROLES } from '@/lib/saved-lists';
import { appendSheetSetup, readAnswer } from '@/lib/sheet-check';
import type {
    IgnoredRow,
    SheetColumns,
    SheetInfo,
    SheetSetup,
} from '@/lib/sheet-check';
import { check as checkRoute } from '@/routes/structure-check';

/** The columns of a saved list without the date, which the registry has nothing to compare with. */
export const STRUCTURE_ROLES = LIST_ROLES.filter(
    (role): role is Exclude<(typeof LIST_ROLES)[number], 'date'> =>
        role !== 'date',
);

export type StructureRole = (typeof STRUCTURE_ROLES)[number];

export type StructureStatus = 'ok' | 'differs' | 'missing' | 'choose';

export type Said<V extends string = string> = { value: V; label: string };

export type StructureField = {
    field: string;
    label: string;
    state:
        | 'match'
        | 'differs'
        | 'registry_empty'
        | 'unread'
        | 'not_compared'
        | 'not_in_sheet';
    state_label: string;
    file: string | null;
    registry: string | null;
};

export type StructureCandidate = {
    person_id: number;
    name: string;
    national_id: string | null;
    governorate: string | null;
    relation: string | null;
    holds_id: boolean;
    deleted: boolean;
};

export type StructureRow = {
    row: number;
    name: string | null;
    national_id: string | null;
    status: Said<StructureStatus>;
    id_check: Said;
    name_check: Said;
    reason: string | null;
    person: {
        id: number;
        name: string | null;
        national_id: string | null;
    } | null;
    registry_name: string | null;
    fields: StructureField[];
    /** The names of the fields that differ, the name among them. */
    differing: string[];
    candidates: StructureCandidate[];
    outside: { name: string | null; relation: string | null }[];
    more: number;
    repeated: number[];
    repeated_count: number;
};

export type StructureSummary = {
    rows: number;
    ok: number;
    differs: number;
    missing: number;
    choose: number;
    repeated: number;
    ignored: number;
};

export type FieldDifference = { field: string; label: string; count: number };

export type StructureCheckResponse = {
    file_sha256: string;
    sheets: SheetInfo[];
    sheet: number;
    other_sheets: string[];
    columns: SheetColumns<StructureRole>;
    needs_columns: boolean;
    summary: StructureSummary;
    field_differences: FieldDifference[];
    ignored: IgnoredRow[];
    rows: StructureRow[];
};

export type StructureUpload = {
    file: File;
    setup: SheetSetup<StructureRole>;
    fileSha256?: string;
};

export function buildStructureForm({
    file,
    setup,
    fileSha256,
}: StructureUpload): FormData {
    const data = new FormData();
    data.append('file', file);
    appendSheetSetup(data, setup, STRUCTURE_ROLES);

    if (fileSha256 !== undefined) {
        data.append('file_sha256', fileSha256);
    }

    return data;
}

/** The file travels in the body, and the server keeps nothing of it. */
export async function checkStructure(
    form: FormData,
): Promise<StructureCheckResponse> {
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

    return readAnswer<StructureCheckResponse>(response);
}

/** What the list shows: everybody, one status, the repeated, or the rows that differ in one field. */
export type StructureFilter =
    'all' | StructureStatus | 'repeated' | `field:${string}`;

function inFilter(row: StructureRow, filter: StructureFilter): boolean {
    if (filter === 'all') {
        return true;
    }

    if (filter === 'repeated') {
        return row.repeated_count > 0;
    }

    if (filter.startsWith('field:')) {
        return row.differing.includes(filter.slice('field:'.length));
    }

    return row.status.value === filter;
}

/** A row with its searchable text, built once so that typing stays fast with thousands of rows. */
export type IndexedStructureRow = {
    row: StructureRow;
    names: string;
    ids: string;
};

export function indexStructureRows(
    rows: StructureRow[],
): IndexedStructureRow[] {
    return rows.map((row) => {
        const names = [
            row.name,
            row.registry_name,
            ...row.candidates.map((candidate) => candidate.name),
        ];
        const ids = [
            row.national_id,
            row.person?.national_id,
            ...row.candidates.map((candidate) => candidate.national_id),
        ];

        return {
            row,
            names: names.map((name) => normalizeArabic(name)).join('\n'),
            ids: toWesternDigits(ids.filter(Boolean).join('\n')),
        };
    });
}

/** Digits are looked for in the IDs, anything else in the names. */
export function filterStructureRows(
    indexed: IndexedStructureRow[],
    filter: StructureFilter,
    query: string,
): StructureRow[] {
    const digits = toWesternDigits(query).replace(/\s/g, '');
    const byId = /^\d+$/.test(digits);
    const needle = byId ? digits : normalizeArabic(query);

    return indexed
        .filter(
            (entry) =>
                inFilter(entry.row, filter) &&
                (needle === '' ||
                    (byId ? entry.ids : entry.names).includes(needle)),
        )
        .map((entry) => entry.row);
}
