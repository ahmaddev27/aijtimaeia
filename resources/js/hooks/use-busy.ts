import { useMemo, useState } from 'react';

/**
 * Tracks one Inertia visit: spread `handlers` into the visit options and read
 * `busy` to put a `loading` state on the button that started it.
 */
export function useBusy() {
    const [busy, setBusy] = useState(false);
    const handlers = useMemo(
        () => ({
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        }),
        [],
    );

    return { busy, handlers };
}
