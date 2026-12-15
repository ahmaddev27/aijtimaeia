import type { ResolvedComponent } from '@inertiajs/react';

type PageModule = { default: ResolvedComponent };

/** What `import.meta.glob<PageModule>(...)` returns: one lazy loader per page file. */
export type PageLoaders = Record<string, () => Promise<PageModule>>;

/** Loads `./pages/<name>.tsx` from the given loaders; an unknown page rejects so Inertia reports it. */
export async function resolvePage(
    pages: PageLoaders,
    name: string,
): Promise<ResolvedComponent> {
    const path = `./pages/${name}.tsx`;
    const load = pages[path];

    if (!load) {
        throw new Error(`Page not found: ${path}`);
    }

    return (await load()).default;
}
