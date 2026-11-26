import { useState } from 'react';

/**
 * Local state that starts from a prop and follows it: when the prop changes (the server sent
 * another value after Back or Forward, or a clear), the state is set to it. It is the
 * "adjust state while rendering" pattern, so there is no extra render with the old value.
 * A page whose typing sends requests must cancel the one in flight on every key, so a late
 * response never puts an older text back into the box.
 */
export function useSyncedState<T>(propValue: T) {
    const [state, setState] = useState(propValue);
    const [seen, setSeen] = useState(propValue);

    if (!Object.is(seen, propValue)) {
        setSeen(propValue);
        setState(propValue);
    }

    return [state, setState] as const;
}
