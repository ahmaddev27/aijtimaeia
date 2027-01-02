import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { leaveWithoutWarning } from '@/hooks/use-unsaved-changes';
import { classifyLookupError, LOOKUP_MESSAGES } from '@/lib/case-study';
import type { CloseName } from '@/lib/close-names';
import { fetchCloseNames, searchableName } from '@/lib/close-names';
import { createRequestScheduler } from '@/lib/request-scheduler';
import { login } from '@/routes';

export const CLOSE_NAMES_DELAY_MS = 400;

export type CloseNamesStatus = 'idle' | 'loading' | 'done';

type Answer = { name: string; rows: CloseName[]; error: string | null };

const NO_ANSWER: Answer = { name: '', rows: [], error: null };

/** The close names of what is being typed: debounced, and only the answer to the newest text is kept. */
export function useCloseNames(
    typed: string,
    enabled: boolean,
    /** Where the names come from; must keep its identity between renders. */
    fetchNames: typeof fetchCloseNames = fetchCloseNames,
) {
    const [answer, setAnswer] = useState<Answer>(NO_ANSWER);
    const name = typed.trim();
    const searchable = enabled && searchableName(name);
    const scheduler = useMemo(
        () =>
            createRequestScheduler<string>(
                CLOSE_NAMES_DELAY_MS,
                (value, ticket) => {
                    const request = new AbortController();

                    fetchNames(value, request.signal)
                        .then((rows) => {
                            if (ticket.isCurrent()) {
                                setAnswer({ name: value, rows, error: null });
                            }
                        })
                        .catch((error: unknown) => {
                            const failure = classifyLookupError(error);

                            if (!ticket.isCurrent() || failure === 'aborted') {
                                return;
                            }

                            if (failure === 'expired') {
                                leaveWithoutWarning(() =>
                                    router.visit(login()),
                                );

                                return;
                            }

                            setAnswer({
                                name: value,
                                rows: [],
                                error: LOOKUP_MESSAGES[failure],
                            });
                        });

                    return () => request.abort();
                },
            ),
        [fetchNames],
    );

    useEffect(() => {
        if (searchable) {
            scheduler.schedule(name);
        }

        return scheduler.cancel;
    }, [scheduler, searchable, name]);

    if (!searchable && answer !== NO_ANSWER) {
        setAnswer(NO_ANSWER);
    }

    let status: CloseNamesStatus = 'idle';

    if (searchable) {
        status = answer.name === name ? 'done' : 'loading';
    }

    return {
        status,
        /** The previous rows stay, unclickable, until the next answer, so the list does not flicker. */
        rows: searchable ? answer.rows : [],
        error: status === 'done' ? answer.error : null,
    };
}
