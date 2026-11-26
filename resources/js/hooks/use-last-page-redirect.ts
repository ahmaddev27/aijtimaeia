import { useEffect } from 'react';

/**
 * A saved link or «Back» can land on a page after the last one (the last row of it was approved
 * meanwhile): the list is empty but the total is not. Move to the last page instead of saying
 * «nothing found».
 */
export function useLastPageRedirect(
    page: number,
    lastPage: number,
    total: number,
    move: (page: number) => void,
) {
    const beyond = total > 0 && lastPage > 0 && page > lastPage;

    useEffect(() => {
        if (beyond) {
            move(lastPage);
        }
        // `move` is a new function on every render; the redirect must run once per overshoot.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [beyond, lastPage]);
}
