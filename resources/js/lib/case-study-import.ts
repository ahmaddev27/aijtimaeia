import { xsrfToken } from '@/lib/case-study';
import { appendCorrections } from '@/lib/import-corrections';
import type { CorrectedCell, Corrections } from '@/lib/import-corrections';
import type { ImportDiffs } from '@/lib/import-diff';
import { appendExclusions } from '@/lib/import-exclusions';
import type { Exclusions } from '@/lib/import-exclusions';
import { preview as previewRoute } from '@/routes/case-studies/import';

export type ImportIssue = {
    row: number;
    column: string | null;
    message: string;
    /** The column key of an error tied to a cell of the file; null for a row as a whole, which cannot be fixed on the page. */
    key?: string | null;
    /** The text of that cell as the check read it, corrections included. */
    value?: string | null;
};

/** The sender of one row and how it was understood: a committee of the system, a governorate, or a free text. */
export type ImportSender = {
    row: number;
    name: string;
    kind: 'committee' | 'governorate' | 'other';
};

export type ImportPreview = {
    ok: boolean;
    file_errors: string[];
    errors: ImportIssue[];
    errors_total: number;
    warnings: ImportIssue[];
    warnings_total: number;
    summary: { rows: number; new_people: number; known_people: number };
    diffs: ImportDiffs;
    /** Only the case-study import has a sender column; the governorate's check leaves it out. */
    senders?: ImportSender[];
    /** The cells the user corrected, echoed so they stay on the page after they pass. */
    corrected?: CorrectedCell[];
    /** The rows the user left out, echoed. */
    excluded?: number[];
    file_sha256: string;
    /** Covers the file with the type and day it was checked with; the import sends it back. */
    import_token?: string;
};

/** What the file is: studies waiting for a decision, or studies that were already disbursed. */
export type ImportType = 'pending' | 'disbursed';

/** The choice of the page: the type (empty until chosen) and, for disbursed studies, the one day of the whole file. */
export type ImportMode = { type: ImportType | ''; disbursedOn: string };

const DISBURSED_DATE = /^\d{4}-\d{2}-\d{2}$/;

/** The messages for the choice that is missing or wrong, by field name; empty when the choice is complete. */
export function modeErrors(
    mode: ImportMode,
    today: string,
): Record<string, string> {
    if (mode.type === '') {
        return { import_type: 'اختر نوع الملف.' };
    }

    if (mode.type === 'pending') {
        return {};
    }

    if (mode.disbursedOn === '') {
        return { disbursed_on: 'اكتب تاريخ الصرف.' };
    }

    if (!DISBURSED_DATE.test(mode.disbursedOn)) {
        return { disbursed_on: 'تاريخ الصرف غير صالح.' };
    }

    return mode.disbursedOn > today
        ? { disbursed_on: 'تاريخ الصرف لا يكون بعد اليوم.' }
        : {};
}

/** The fields that carry the choice to the server: the day only goes with disbursed studies. */
export function modeFields(mode: ImportMode): Record<string, string> {
    if (mode.type === '') {
        return {};
    }

    return mode.type === 'disbursed'
        ? { import_type: mode.type, disbursed_on: mode.disbursedOn }
        : { import_type: mode.type };
}

export type ImportResult = {
    import_id: number;
    count: number;
    first_number: string;
    last_number: string;
    /** The Excel rows the user left out of this import. */
    excluded?: number[];
};

/** The check was refused: `fields` holds the validation messages by field name, empty for any other status. */
export class PreviewError extends Error {
    constructor(
        readonly status: number,
        readonly fields: Record<string, string>,
    ) {
        super(String(status));
    }
}

export const MAX_FILE_BYTES = 2 * 1024 * 1024;

const PREVIEW_MESSAGES = {
    throttled: 'محاولات كثيرة، انتظر قليلاً ثم أعد الفحص.',
    expired: 'انتهت جلستك أو تحتاج إلى تأكيد كلمة المرور. أعد تحميل الصفحة.',
    failed: 'تعذّر فحص الملف، حاول مرة أخرى.',
};

/** The message of a refused check that is not a validation error. */
export function previewFailureMessage(status: number): string {
    if (status === 429) {
        return PREVIEW_MESSAGES.throttled;
    }

    return [401, 419, 423].includes(status)
        ? PREVIEW_MESSAGES.expired
        : PREVIEW_MESSAGES.failed;
}

type ErrorBody = { errors?: Record<string, string[]> };

/** The first message of each field of a 422 body. */
export function firstMessages(body: ErrorBody | null): Record<string, string> {
    const errors = body?.errors ?? {};

    return Object.fromEntries(
        Object.entries(errors).map(([field, messages]) => [
            field,
            messages[0] ?? '',
        ]),
    );
}

/** The file, the choice, the cells fixed on the page and the rows left out are all the check sends: each row carries its own sender. */
export function importFormData(
    file: File,
    mode?: ImportMode,
    corrections: Corrections = {},
    excluded: Exclusions = [],
): FormData {
    const data = new FormData();
    data.append('file', file);

    Object.entries(mode ? modeFields(mode) : {}).forEach(([name, value]) =>
        data.append(name, value),
    );
    appendCorrections(data, corrections);
    appendExclusions(data, excluded);

    return data;
}

/** Sends the file to be checked. Nothing is stored by the server, and the answer is never cached. */
export async function previewImport(
    file: File,
    mode?: ImportMode,
    corrections: Corrections = {},
    excluded: Exclusions = [],
    signal?: AbortSignal,
): Promise<ImportPreview> {
    const response = await fetch(previewRoute.url(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: importFormData(file, mode, corrections, excluded),
        signal,
    });

    if (response.status === 422) {
        throw new PreviewError(422, firstMessages(await response.json()));
    }

    if (!response.ok) {
        throw new PreviewError(response.status, {});
    }

    return response.json();
}
