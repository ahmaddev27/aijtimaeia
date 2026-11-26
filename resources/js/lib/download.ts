export type DownloadResult =
    | { ok: true; blob: Blob; filename: string }
    | { ok: false; message: string };

const FALLBACK_NAME = 'download';

/** The Arabic text for a refused download; the page the user is on stays where it is. */
export function downloadErrorMessage(status: number): string {
    if (status === 429) {
        return 'تجاوزت حدّ التصدير المسموح في الساعة، حاول لاحقاً.';
    }

    if (status === 403) {
        return 'لا تملك صلاحية تنزيل هذا الملف.';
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

/**
 * Reads the file in the background instead of navigating the window to it, so a refusal (the hourly export limit, a lost
 * session, no permission) becomes a message and the page, its filters and its draft stay. The browser holds the bytes only
 * until they are saved; the server stores nothing. A real file always carries an attachment header, so a login page that a
 * redirect answers with is not saved as a file.
 */
export async function fetchDownload(href: string): Promise<DownloadResult> {
    const response = await fetch(href, {
        credentials: 'same-origin',
        headers: { Accept: '*/*', 'X-Requested-With': 'XMLHttpRequest' },
    });
    const disposition = response.headers.get('Content-Disposition');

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

/** Hands the bytes to the browser's save flow and frees them. */
export function saveBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = filename;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 0);
}
