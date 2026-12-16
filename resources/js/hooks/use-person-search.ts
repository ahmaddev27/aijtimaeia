import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import type { SearchState } from '@/lib/persons';
import { buildParams, DEBOUNCE_MS } from '@/lib/persons';
import { createRequestScheduler } from '@/lib/request-scheduler';
import { index } from '@/routes/persons';

/** Only the table's props are reloaded; lookups and column options stay as they are. */
const PARTIAL = [
    'results',
    'searchError',
    'query',
    'filters',
    'sort',
    'dir',
];

type Search = { state: SearchState; replace: boolean };

/**
 * The URL is the state: every change is a partial Inertia visit that keeps the component state,
 * and typing is debounced so a pause sends one request and the previous one is cancelled.
 * Typing replaces the history entry (a search box makes no Back steps); a filter, a sort or a
 * page adds one, so Back returns to the previous criteria.
 */
export function usePersonSearch() {
    const [loading, setLoading] = useState(false);
    const scheduler = useMemo(
        () =>
            createRequestScheduler<Search>(
                DEBOUNCE_MS,
                ({ state, replace }, ticket) => {
                    let cancel: (() => void) | undefined;

                    router.get(index.url(), buildParams(state), {
                        preserveState: true,
                        preserveScroll: true,
                        replace,
                        only: PARTIAL,
                        onCancelToken: (token) => {
                            cancel = () => token.cancel();
                        },
                        onStart: () => setLoading(true),
                        onFinish: () => {
                            if (ticket.isCurrent()) {
                                setLoading(false);
                            }
                        },
                    });

                    return () => cancel?.();
                },
            ),
        [],
    );

    useEffect(() => scheduler.cancel, [scheduler]);

    return {
        loading,
        /**
         * Debounced: for the search box. The skeleton shows at once, so the previous results never stay under
         * a newer text while the pause runs.
         */
        typed: (state: SearchState) => {
            setLoading(true);
            scheduler.schedule({ state, replace: true });
        },
        /** Immediate: for filters, sorting and paging. */
        go: (state: SearchState) => scheduler.flush({ state, replace: false }),
    };
}
