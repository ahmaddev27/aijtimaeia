import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { RefObject } from 'react';
import { useSidebar } from '@/components/ui/sidebar';
import {
    closedContentHeight,
    navigationFits,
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

/** The sidebar's scroll area: header and footer sit outside it. */
const scrollAreaOf = (nav: HTMLElement | null): HTMLElement | null =>
    nav?.closest<HTMLElement>('[data-sidebar="content"]') ?? null;

/**
 * Whether the whole navigation, open, fits the sidebar's scroll area. The
 * required height (rendered nav + the items of closed groups, which are not in
 * the DOM) is the same whichever groups are open, so it cannot oscillate.
 * Assumed true until the first measurement so a tall screen never flashes closed.
 */
function useNavigationFits(
    navRef: RefObject<HTMLElement | null>,
    groups: VisibleNavGroup[],
    isOpenWith: (fits: boolean) => (id: string) => boolean,
): boolean {
    const { state, isMobile } = useSidebar();
    const iconMode = state === 'collapsed' && !isMobile;
    const [fits, setFits] = useState(true);
    const measure = useRef<() => void>(() => {});

    // Icon mode forces every group open, so the closed-group arithmetic would double count.
    useLayoutEffect(() => {
        measure.current = () => {
            const nav = navRef.current;
            const area = scrollAreaOf(nav);

            if (!nav || !area || iconMode) {
                return;
            }

            setFits(
                navigationFits({
                    available: area.clientHeight,
                    current: nav.offsetHeight,
                    closed: closedContentHeight(groups, isOpenWith(fits)),
                }),
            );
        };
        measure.current();
    });

    useEffect(() => {
        const area = scrollAreaOf(navRef.current);

        if (!area || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(() => measure.current());

        observer.observe(area);

        return () => observer.disconnect();
    }, [navRef]);

    return fits;
}

/**
 * Open/closed state of the collapsible sidebar groups. An untouched group is
 * open when the whole navigation fits the sidebar, otherwise closed; the group
 * holding the current page opens when the page moves into it. Only a click on
 * a heading is saved in the browser. Attach `navRef` to the nav element.
 */
export function useOpenNavGroups(
    groups: VisibleNavGroup[],
    activeGroupId: string | null,
) {
    const navRef = useRef<HTMLElement | null>(null);
    const raw = useSyncExternalStore(subscribe, readRaw, () => '');
    const stored = useMemo<OpenGroups>(() => parseOpenGroups(raw), [raw]);
    const [autoOpened, setAutoOpened] = useState(activeGroupId);
    const [seenActive, setSeenActive] = useState(activeGroupId);

    if (seenActive !== activeGroupId) {
        setSeenActive(activeGroupId);
        setAutoOpened(activeGroupId);
    }

    const isOpenWith = useCallback(
        (fits: boolean) => (id: string) =>
            resolveGroupOpen({
                stored: stored[id],
                fits,
                autoOpened: id === autoOpened,
            }),
        [stored, autoOpened],
    );

    const fits = useNavigationFits(navRef, groups, isOpenWith);

    const setOpen = useCallback((id: string, open: boolean) => {
        setAutoOpened((current) => (current === id ? null : current));
        saveGroupOpen(id, open);
    }, []);

    return { isOpen: isOpenWith(fits), setOpen, navRef };
}
