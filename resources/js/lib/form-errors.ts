/** Selector of a control a server error was tied to (see `linkErrorToControl`). */
export const INVALID_SELECTOR = '[aria-invalid="true"]';

type AttributeHolder = Pick<
    Element,
    'getAttribute' | 'setAttribute' | 'removeAttribute' | 'hasAttribute'
>;

function tokens(value: string | null): string[] {
    return (value ?? '').split(/\s+/).filter((token) => token !== '');
}

/**
 * Marks the control invalid and points `aria-describedby` at the error message.
 * Returns an undo function that removes only what this call added, so a control that
 * already reports its own invalid state (DateField) keeps it.
 */
export function linkErrorToControl(
    control: AttributeHolder,
    errorId: string,
): () => void {
    const markedInvalid = !control.hasAttribute('aria-invalid');
    const described = tokens(control.getAttribute('aria-describedby'));
    const addedToken = !described.includes(errorId);

    if (markedInvalid) {
        control.setAttribute('aria-invalid', 'true');
    }

    if (addedToken) {
        control.setAttribute(
            'aria-describedby',
            [...described, errorId].join(' '),
        );
    }

    return () => {
        if (markedInvalid) {
            control.removeAttribute('aria-invalid');
        }

        if (addedToken) {
            unlinkToken(control, errorId);
        }
    };
}

function unlinkToken(control: AttributeHolder, errorId: string): void {
    const rest = tokens(control.getAttribute('aria-describedby')).filter(
        (token) => token !== errorId,
    );

    if (rest.length === 0) {
        control.removeAttribute('aria-describedby');
    } else {
        control.setAttribute('aria-describedby', rest.join(' '));
    }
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
