import { xsrfToken } from '@/lib/case-study';

export type DownloadResult =
    | { ok: true; blob: Blob; filename: string }
    | { ok: false; message: string; confirmUrl?: string };

const FALLBACK_NAME = 'download';

/** The Arabic text for a refused download; the page the user is on stays where it is. */
export function downloadErrorMessage(status: number): string {
    if (status === 429) {
        return 'تجاوزت حدّ التصدير المسموح في الساعة، حاول لاحقاً.';
    }

    if (status === 403) {
        return 'لا تملك صلاحية تنزيل هذا الملف.';
    }

    if (status === 423) {
        return 'يلزم تأكيد كلمة المرور أولاً، سننقلك إلى صفحة التأكيد.';
    }

    if (status === 401 || status === 419) {
        return 'انتهت جلستك، سجّل الدخول من جديد ثم حاول مرة أخرى.';
    }

    return 'تعذّر تنزيل الملف، حاول مرة أخرى.';
}

/** The file name from a Content-Disposition header (`filename*` first, then `filename`), or null. */
export function filenameFromDisposition(header: string | null): string | null {
    if (!header) {
        return null;
    }

    const encoded = header.match(/filename\*\s*=\s*UTF-8''([^;]+)/i)?.[1];

    if (encoded) {
        try {
            return decodeURIComponent(encoded.trim());
        } catch {
            return null;
        }
    }

    const plain = header.match(/filename\s*=\s*"?([^";]+)"?/i)?.[1];

    return plain ? plain.trim() : null;
}

/** True when a background request was redirected to the page that asks for the password. */
export function wasSentToConfirm(response: Response): boolean {
    return response.redirected && new URL(response.url).pathname.endsWith('/confirm-password');
}

/** Where the server asks the password to be confirmed (a 423 answer carries it), or undefined for a malformed body. */
async function readConfirmUrl(response: Response): Promise<string | undefined> {
    try {
        const body = (await response.json()) as { confirm_url?: unknown };

        return typeof body.confirm_url === 'string'
            ? body.confirm_url
            : undefined;
    } catch {
        return undefined;
    }
}

/** The file of an attachment answer, or the message of a refusal. */
async function downloadResult(response: Response): Promise<DownloadResult> {
    const disposition = response.headers.get('Content-Disposition');

    if (response.status === 423) {
        return {
            ok: false,
            message: downloadErrorMessage(423),
            confirmUrl: await readConfirmUrl(response),
        };
    }

    if (!response.ok || !disposition || response.redirected) {
        const status = response.redirected ? 401 : response.status;

        return { ok: false, message: downloadErrorMessage(status) };
    }

    return {
        ok: true,
        blob: await response.blob(),
        filename: filenameFromDisposition(disposition) ?? FALLBACK_NAME,
    };
}

/**
 * Reads the file in the background instead of navigating the window to it, so a refusal (the hourly export limit, a lost
 * session, no permission, a password to confirm) becomes a message and the page, its filters and its draft stay. The browser holds the bytes only
 * until they are saved; the server stores nothing. A real file always carries an attachment header, so a login page that a
 * redirect answers with is not saved as a file.
 */
export async function fetchDownload(href: string): Promise<DownloadResult> {
    const response = await fetch(href, {
        credentials: 'same-origin',
        headers: { Accept: '*/*', 'X-Requested-With': 'XMLHttpRequest' },
    });

    return downloadResult(response);
}

/** The first field message of a refused upload, or undefined for any other body. */
async function readFieldMessage(
    response: Response,
): Promise<string | undefined> {
    try {
        const body = (await response.json()) as {
            errors?: Record<string, string[]>;
        };

        return Object.values(body.errors ?? {})[0]?.[0];
    } catch {
        return undefined;
    }
}

/**
 * fetchDownload for a file that is built from an upload: the body carries the upload again, so a refused field is
 * answered with its own message.
 */
export async function postDownload(
    href: string,
    body: FormData,
): Promise<DownloadResult> {
    const response = await fetch(href, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body,
    });

    if (response.status === 422) {
        const message = await readFieldMessage(response);

        return { ok: false, message: message ?? downloadErrorMessage(422) };
    }

    return downloadResult(response);
}

/** iOS Safari starts reading the object URL after the click returns and saves an empty file when it is revoked at once. */
export const REVOKE_DELAY_MS = 60_000;

/** Hands the bytes to the browser's save flow; the one URL it made is freed after REVOKE_DELAY_MS. */
export function saveBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = filename;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), REVOKE_DELAY_MS);
}
