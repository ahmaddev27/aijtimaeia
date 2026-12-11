import { createElement } from 'react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { vi } from 'vitest';

/** Spies for the parts of `@inertiajs/react` that components call. */
export const inertia = {
    router: {
        get: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        patch: vi.fn(),
        delete: vi.fn(),
        visit: vi.fn(),
        replace: vi.fn(),
        reload: vi.fn(),
        on: vi.fn(() => () => {}),
    },
    page: { props: {} as Record<string, unknown>, url: '/' },
};

type LinkProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'> & {
    href: string | { url: string };
    children?: ReactNode;
};

function Link({ href, children, ...rest }: LinkProps) {
    const url = typeof href === 'string' ? href : href.url;

    return createElement('a', { href: url, ...rest }, children);
}

/** Set the props `usePage().props` returns for the next render. */
export function setPageProps(props: Record<string, unknown>, url = '/'): void {
    inertia.page = { props, url };
}

/** Clear every spy and reset the page; call it from `beforeEach`. */
export function resetInertia(): void {
    Object.values(inertia.router).forEach((spy) => spy.mockReset());
    inertia.router.on.mockImplementation(() => () => {});
    inertia.page = { props: {}, url: '/' };
}

/**
 * Factory for `vi.mock('@inertiajs/react', ...)`:
 *
 *     vi.mock('@inertiajs/react', async () =>
 *         (await import('@/test/inertia')).inertiaMock(),
 *     );
 */
export function inertiaMock() {
    return {
        router: inertia.router,
        usePage: () => inertia.page,
        Link,
        Head: () => null,
    };
}
