import { useCallback, useEffect, useMemo, useSyncExternalStore } from 'react';
import { parseOpenGroups } from '@/lib/navigation-groups';
import type { OpenGroups } from '@/lib/navigation-groups';

const STORAGE_KEY = 'sidebar-open-groups';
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

function setGroupOpen(id: string, open: boolean): void {
    const next = { ...parseOpenGroups(readRaw()), [id]: open };

    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch {
        // Private mode or a full quota: the menu still works for this visit.
    }

    listeners.forEach((listener) => listener());
}

/**
 * Open/closed state of the collapsible sidebar groups, saved in the browser.
 * A group the user never touched is open only when it holds the current page,
 * and moving into a group opens it.
 */
export function useOpenNavGroups(activeGroupId: string | null) {
    const raw = useSyncExternalStore(subscribe, readRaw, () => '');
    const stored = useMemo<OpenGroups>(() => parseOpenGroups(raw), [raw]);

    useEffect(() => {
        if (activeGroupId) {
            setGroupOpen(activeGroupId, true);
        }
    }, [activeGroupId]);

    const isOpen = useCallback(
        (id: string) => stored[id] ?? id === activeGroupId,
        [stored, activeGroupId],
    );

    return { isOpen, setOpen: setGroupOpen };
}
