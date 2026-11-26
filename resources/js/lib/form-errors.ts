/** Selector of a control a server error was tied to (see `useFieldAria`). */
export const INVALID_SELECTOR = '[aria-invalid="true"]';

/** Adds the error's id to what the control already points at, once. */
export function mergeDescribedBy(
    own: string | undefined,
    errorId: string,
): string {
    const tokens = (own ?? '').split(/\s+/).filter((token) => token !== '');

    return (tokens.includes(errorId) ? tokens : [...tokens, errorId]).join(
        ' ',
    );
}

/** The first invalid control in document order; inside an open dialog when there is one. */
export function firstInvalidControl(doc: Document): HTMLElement | null {
    const scope = doc.querySelector('[role="dialog"]') ?? doc;

    return scope.querySelector<HTMLElement>(INVALID_SELECTOR);
}

/** Scrolls the first invalid control into view and focuses it. */
export function focusFirstError(doc: Document = document): boolean {
    const control = firstInvalidControl(doc);

    if (!control) {
        return false;
    }

    const calm = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    control.scrollIntoView({
        block: 'center',
        behavior: calm ? 'auto' : 'smooth',
    });
    control.focus({ preventScroll: true });

    return true;
}

/** Waits two frames so React has painted the errors before looking for them. */
export function focusFirstErrorSoon(doc: Document = document): void {
    window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => {
            focusFirstError(doc);
        });
    });
}
