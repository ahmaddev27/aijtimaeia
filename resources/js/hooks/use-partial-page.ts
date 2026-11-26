import { router, usePage } from '@inertiajs/react';

/** The path of the page on screen, from Inertia, so nothing reads `window` (SSR stays possible). */
export const pathOf = (url: string): string => url.split('?')[0];

/** Goes to another page of one paged prop: only that prop is reloaded, and Back is not stepped. */
export function usePartialPage(prop: string, param: string) {
    const { url } = usePage();

    return (page: number) =>
        router.get(
            pathOf(url),
            { [param]: page },
            {
                only: [prop],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
}
