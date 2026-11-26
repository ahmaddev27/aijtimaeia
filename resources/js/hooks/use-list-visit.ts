import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { DEBOUNCE_MS } from '@/lib/persons';
import { createRequestScheduler } from '@/lib/request-scheduler';

export type ListQuery = Record<string, string | number>;

type Visit = { query: ListQuery; replace: boolean };

/**
 * The visits of a list page whose URL is its state:
 * - `typed` waits for a pause and replaces the history entry (a search box makes no Back steps);
 * - `go` is immediate and adds a history entry (a filter, a sort, a page).
 * A new visit cancels the one in flight, so an old response never overwrites a newer one.
 */
export function useListVisit(url: string) {
    const [busy, setBusy] = useState(false);
    const scheduler = useMemo(
        () =>
            createRequestScheduler<Visit>(
                DEBOUNCE_MS,
                ({ query, replace }, ticket) => {
                    let cancel: (() => void) | undefined;

                    router.get(url, query, {
                        preserveState: true,
                        preserveScroll: true,
                        replace,
                        onCancelToken: (token) => {
                            cancel = () => token.cancel();
                        },
                        onStart: () => setBusy(true),
                        onFinish: () => {
                            if (ticket.isCurrent()) {
                                setBusy(false);
                            }
                        },
                    });

                    return () => cancel?.();
                },
            ),
        [url],
    );

    useEffect(() => scheduler.cancel, [scheduler]);

    return {
        busy,
        typed: (query: ListQuery) =>
            scheduler.schedule({ query, replace: true }),
        go: (query: ListQuery) => scheduler.flush({ query, replace: false }),
    };
}
