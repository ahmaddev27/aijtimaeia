import { xsrfToken } from '@/lib/case-study';

const SESSION_ENDED = 'انتهت الجلسة، أعد تحميل الصفحة ثم حاول مرة أخرى.';
const FAILED = 'تعذّر تنفيذ الطلب، حاول مرة أخرى.';

/** A refused JSON request, with the Arabic message to show. */
export class IntakeRequestError extends Error {}

type Failure = { message?: string; errors?: Record<string, string[]> };

async function failureMessage(response: Response): Promise<string> {
    if (response.status === 401 || response.status === 419) {
        return SESSION_ENDED;
    }

    const body = (await response.json().catch(() => ({}))) as Failure;
    const first = Object.values(body.errors ?? {})[0]?.[0];

    return first ?? body.message ?? FAILED;
}

/**
 * Posts JSON and reads JSON back. The ticket numbers travel this way, not through an Inertia visit, so they are
 * never put in the session or in the page props.
 */
export async function postJson<T>(url: string, body: object = {}): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new IntakeRequestError(await failureMessage(response));
    }

    return (await response.json()) as T;
}

export function requestMessage(error: unknown): string {
    return error instanceof IntakeRequestError ? error.message : FAILED;
}
