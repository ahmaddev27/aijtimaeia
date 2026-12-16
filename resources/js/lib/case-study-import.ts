import { xsrfToken } from '@/lib/case-study';
import type { ImportDiffs } from '@/lib/import-diff';
import { preview as previewRoute } from '@/routes/case-studies/import';

export type ImportIssue = {
    row: number;
    column: string | null;
    message: string;
};

/** The sender of one row and how it was understood: a committee of the system, or a free text. */
export type ImportSender = {
    row: number;
    name: string;
    kind: 'committee' | 'other';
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
    file_sha256: string;
};

export type ImportResult = {
    import_id: number;
    count: number;
    first_number: string;
    last_number: string;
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

/** The file is all the check sends: each row carries its own sender. */
export function importFormData(file: File): FormData {
    const data = new FormData();
    data.append('file', file);

    return data;
}

/** Sends the file to be checked. Nothing is stored by the server, and the answer is never cached. */
export async function previewImport(
    file: File,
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
        body: importFormData(file),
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
