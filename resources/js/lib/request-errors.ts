export const NETWORK_ERROR_MESSAGE =
    'تعذّر الاتصال بالخادم. تحقق من الإنترنت ثم حاول مرة أخرى.';
export const THROTTLED_MESSAGE = 'طلبات كثيرة في وقت قصير. حاول بعد قليل.';
export const FORBIDDEN_MESSAGE = 'لا تملك صلاحية تنفيذ هذا الإجراء.';
export const SERVER_ERROR_MESSAGE =
    'حدث خطأ غير متوقع. حاول مرة أخرى، وإن تكرر فأبلغ المسؤول.';

/** The Arabic notice for a response Inertia could not use as a page (never a 419, which logs in again). */
export function responseErrorMessage(status: number): string {
    return status === 403 ? FORBIDDEN_MESSAGE : SERVER_ERROR_MESSAGE;
}

export const UNSAVED_CHANGES_MESSAGE =
    'لديك تعديلات غير محفوظة. هل تريد مغادرة الصفحة وفقدانها؟';

type VisitLike = {
    method: string;
    url: { pathname: string };
    prefetch?: boolean;
};

/**
 * Only a move to another page with unsaved edits needs a warning, not a save or a filter on this page.
 * A hover prefetch is no move: Inertia fires the same `before` event for it, and answering it with the
 * prompt would ask before any click and then resend the prefetch, which never leaves the page.
 */
export function shouldWarnBeforeLeaving(
    dirty: boolean,
    visit: VisitLike,
    currentPath: string,
): boolean {
    return (
        dirty &&
        !visit.prefetch &&
        visit.method.toLowerCase() === 'get' &&
        visit.url.pathname !== currentPath
    );
}
