import { useCallback, useMemo, useState, useSyncExternalStore } from 'react';
import {
    fullNavigationHeight,
    parseOpenGroups,
    resolveGroupOpen,
} from '@/lib/navigation-groups';
import type { OpenGroups, VisibleNavGroup } from '@/lib/navigation-groups';

/** v2: the first version saved states the user never chose, so it is dropped once. */
const STORAGE_KEY = 'sidebar-open-groups:v2';
const listeners = new Set<() => void>();

function readRaw(): string {
    try {
        return window.localStorage.getItem(STORAGE_KEY) ?? '';
    } catch {
        return '';
    }
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);
    window.addEventListener('storage', listener);

    return () => {
        listeners.delete(listener);
        window.removeEventListener('storage', listener);
    };
}

function saveGroupOpen(id: string, open: boolean): void {
    const next = { ...parseOpenGroups(readRaw()), [id]: open };

    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch {
        // Private mode or a full quota: the menu still works for this visit.
    }

    listeners.forEach((listener) => listener());
}

/** True while the viewport is tall enough to show the whole navigation open. */
function useNavigationFits(groups: VisibleNavGroup[]): boolean {
    const query = `(min-height: ${fullNavigationHeight(groups)}px)`;
    const subscribeToQuery = useCallback(
        (onChange: () => void) => {
            const media = window.matchMedia(query);

            media.addEventListener('change', onChange);

            return () => media.removeEventListener('change', onChange);
        },
        [query],
    );

    return useSyncExternalStore(
        subscribeToQuery,
        () => window.matchMedia(query).matches,
        () => false,
    );
}

/**
 * Open/closed state of the collapsible sidebar groups. An untouched group is
 * open when the whole navigation fits the viewport, otherwise closed; the
 * group holding the current page opens when the page moves into it. Only a
 * click on a heading is saved in the browser.
 */
export function useOpenNavGroups(
    groups: VisibleNavGroup[],
    activeGroupId: string | null,
) {
    const raw = useSyncExternalStore(subscribe, readRaw, () => '');
    const stored = useMemo<OpenGroups>(() => parseOpenGroups(raw), [raw]);
    const fits = useNavigationFits(groups);
    const [autoOpened, setAutoOpened] = useState(activeGroupId);
    const [seenActive, setSeenActive] = useState(activeGroupId);

    if (seenActive !== activeGroupId) {
        setSeenActive(activeGroupId);
        setAutoOpened(activeGroupId);
    }

    const isOpen = useCallback(
        (id: string) =>
            resolveGroupOpen({
                stored: stored[id],
                fits,
                autoOpened: id === autoOpened,
            }),
        [stored, fits, autoOpened],
    );

    const setOpen = useCallback((id: string, open: boolean) => {
        setAutoOpened((current) => (current === id ? null : current));
        saveGroupOpen(id, open);
    }, []);

    return { isOpen, setOpen };
}
