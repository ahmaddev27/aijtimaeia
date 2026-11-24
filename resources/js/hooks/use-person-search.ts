import { router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { SearchState } from '@/lib/persons';
import { buildParams, DEBOUNCE_MS } from '@/lib/persons';
import { createRequestScheduler } from '@/lib/request-scheduler';
import { index } from '@/routes/persons';

/** Only the table's props are reloaded; lookups and column options stay as they are. */
const PARTIAL = ['results', 'query', 'filters', 'sort', 'dir'];

/**
 * The URL is the state: every change is a partial Inertia visit that keeps the component state,
 * and typing is debounced so a pause sends one request and the previous one is cancelled.
 */
export function usePersonSearch(current: SearchState) {
    const [loading, setLoading] = useState(false);
    const latest = useRef(current);

    useEffect(() => {
        latest.current = current;
    }, [current]);

    const scheduler = useMemo(
        () =>
            createRequestScheduler<SearchState>(
                DEBOUNCE_MS,
                (state, ticket) => {
                    let cancel: (() => void) | undefined;

                    router.get(index.url(), buildParams(state), {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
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
        /** Debounced: for the search box. */
        typed: (state: SearchState) => scheduler.schedule(state),
        /** Immediate: for filters, sorting and paging. */
        go: (state: SearchState) => scheduler.flush(state),
        latest,
    };
}
