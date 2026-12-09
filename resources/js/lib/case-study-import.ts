import { xsrfToken } from '@/lib/case-study';
import type { ImportDiffs } from '@/lib/import-diff';
import { preview as previewRoute } from '@/routes/case-studies/import';

export type ImportIssue = {
    row: number;
    column: string | null;
    message: string;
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
    file_sha256: string;
};

export type ImportResult = {
    import_id: number;
    count: number;
    first_number: string;
    last_number: string;
};

export type SenderFields = {
    sender_type: string;
    sender_committee_id: string;
    sender_name: string;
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

/** The sender fields are sent only when they carry a value, so an empty one gets the server's own message. */
export function importFormData(file: File, sender: SenderFields): FormData {
    const data = new FormData();
    data.append('file', file);

    for (const [key, value] of Object.entries(sender)) {
        if (value !== '') {
            data.append(key, value);
        }
    }

    return data;
}

/** Sends the file to be checked. Nothing is stored by the server, and the answer is never cached. */
export async function previewImport(
    file: File,
    sender: SenderFields,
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
        body: importFormData(file, sender),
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
