import { useState } from 'react';

type Retained<T> = { value: T | null; open: boolean; session: number };

/**
 * Keeps a dialog mounted through its exit animation. `value` is what the dialog shows (the last non-null
 * input, so the content does not vanish while it fades out), `open` is the live state to give the dialog, and
 * `session` changes on every opening so a form keyed by it starts fresh each time without being reset mid-close.
 */
export function useDialogExit<T>(input: T | null): {
    value: T | null;
    open: boolean;
    session: number;
} {
    const [state, setState] = useState<Retained<T>>({
        value: input,
        open: input !== null,
        session: 0,
    });
    const open = input !== null;

    if (open && (!state.open || input !== state.value)) {
        setState({
            value: input,
            open: true,
            session: state.open ? state.session : state.session + 1,
        });
    } else if (!open && state.open) {
        setState({ ...state, open: false });
    }

    return { value: state.value, open, session: state.session };
}
