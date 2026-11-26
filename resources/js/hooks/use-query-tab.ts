import { router, usePage } from '@inertiajs/react';
import { useSyncedState } from '@/hooks/use-synced-state';

const BASE = 'http://localhost';

/** The value of `param` in an Inertia page url, when it is one of `keys`. */
export function tabFromUrl<T extends string>(
    url: string,
    keys: readonly T[],
    param = 'tab',
): T | undefined {
    const wanted = new URL(url, BASE).searchParams.get(param);

    return keys.find((key) => key === wanted);
}

/**
 * A tab that lives in the URL (?tab=) so a reload or a shared link opens the same tab. The url
 * comes from Inertia and a change is a client-side replace (no request), so Back and SSR work.
 */
export function useQueryTab<T extends string>(
    keys: readonly T[],
    fallback: T,
    param = 'tab',
) {
    const { url } = usePage();
    const [tab, setTab] = useSyncedState(
        tabFromUrl(url, keys, param) ?? fallback,
    );

    const select = (key: string) => {
        const next = keys.find((candidate) => candidate === key);

        if (!next) {
            return;
        }

        const target = new URL(url, BASE);
        target.searchParams.set(param, next);
        setTab(next);
        router.replace({
            url: target.pathname + target.search,
            preserveScroll: true,
            preserveState: true,
        });
    };

    return [tab, select] as const;
}
