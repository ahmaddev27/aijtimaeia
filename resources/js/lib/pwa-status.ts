/**
 * The one place that knows whether the app can be installed or updated. It starts with the app entry, because the
 * browser fires `beforeinstallprompt` once, long before any menu that offers it is opened.
 */
import {
    isNewerBuildDeployed,
    throttleCheck,
    watchForNewBuild,
} from '@/lib/app-version';
import { isIosDevice, isStandaloneDisplay } from '@/lib/pwa';
import {
    loadDismissals,
    NO_DISMISSALS,
    saveDismissals,
} from '@/lib/pwa-dismissals';
import type { PwaDismissals } from '@/lib/pwa-dismissals';

export type InstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

export type PwaAction = 'update' | 'install' | 'ios';

export type PwaSnapshot = PwaDismissals & {
    installEvent: InstallPromptEvent | null;
    ios: boolean;
    installed: boolean;
    updateAvailable: boolean;
    updateDismissed: boolean;
    updateAnnounced: boolean;
    /** The card that is open in the dialog. */
    dialog: PwaAction | null;
};

type PwaStatusOptions = {
    /** URL of the running entry file; null turns the update check off (development). */
    entryUrl: string | null;
    reload?: () => void;
    fetcher?: typeof fetch;
    now?: () => number;
};

export const INSTALL_SNOOZE_MS = 14 * 24 * 60 * 60_000;

const INITIAL: PwaSnapshot = {
    ...NO_DISMISSALS,
    installEvent: null,
    ios: false,
    installed: false,
    updateAvailable: false,
    updateDismissed: false,
    updateAnnounced: false,
    dialog: null,
};

let snapshot = INITIAL;
let reloadPage = () => window.location.reload();
let clock: () => number = Date.now;
const listeners = new Set<() => void>();

function update(patch: Partial<PwaSnapshot>): void {
    snapshot = { ...snapshot, ...patch };
    listeners.forEach((listener) => listener());
}

/** Merged into what is stored now, so a tab opened earlier does not undo a choice made in another one. */
function remember(patch: Partial<PwaDismissals>): void {
    update(patch);
    saveDismissals({ ...loadDismissals(), ...patch });
}

export function subscribePwaStatus(listener: () => void): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

export const getPwaSnapshot = (): PwaSnapshot => snapshot;

export const getServerPwaSnapshot = (): PwaSnapshot => INITIAL;

/** What the user can do right now, whether or not they waved the offer away. */
export function availableAction(state: PwaSnapshot): PwaAction | null {
    if (state.updateAvailable) {
        return 'update';
    }

    if (state.installed) {
        return null;
    }

    if (state.installEvent) {
        return 'install';
    }

    return state.ios ? 'ios' : null;
}

/** What deserves a place in the header: an available action that was not waved away. */
export function widgetState(state: PwaSnapshot, now: number): PwaAction | null {
    const action = availableAction(state);

    if (action === 'install' && now < state.installSnoozedUntil) {
        return null;
    }

    return action === 'ios' && state.iosHintSeen ? null : action;
}

/** The one-off notice still owed for the current state. */
export function pendingNotice(
    state: PwaSnapshot,
    now: number,
): PwaAction | null {
    const action = widgetState(state, now);

    if (action === 'update') {
        return state.updateAnnounced || state.updateDismissed ? null : action;
    }

    return state.installAnnounced ? null : action;
}

export function markAnnounced(action: PwaAction): void {
    if (action === 'update') {
        update({ updateAnnounced: true });

        return;
    }

    remember({ installAnnounced: true });
}

export const openPwaDialog = (action: PwaAction): void =>
    update({ dialog: action });

export const closePwaDialog = (): void => update({ dialog: null });

export function snoozeInstall(): void {
    closePwaDialog();
    remember({ installSnoozedUntil: clock() + INSTALL_SNOOZE_MS });
}

export function acknowledgeIosHint(): void {
    closePwaDialog();
    remember({ iosHintSeen: true });
}

export function dismissUpdate(): void {
    update({ updateDismissed: true, dialog: null });
}

/** The only path that reloads the page: a press on the update button. */
export function applyUpdate(): void {
    reloadPage();
}

/** Opens the browser's own prompt. A captured event works once, so it is dropped whatever the answer is. */
export async function promptInstall(): Promise<void> {
    const event = snapshot.installEvent;

    if (!event) {
        return;
    }

    update({ installEvent: null, dialog: null });

    try {
        await event.prompt();

        if ((await event.userChoice).outcome === 'dismissed') {
            snoozeInstall();
        }
    } catch {
        // The browser refused to show it; it sends a new event when it is ready again.
    }
}

function onInstallPrompt(event: Event): void {
    event.preventDefault();
    update({ installEvent: event as InstallPromptEvent });
}

function onInstalled(): void {
    update({
        installed: true,
        installEvent: null,
        dialog: snapshot.dialog === 'update' ? 'update' : null,
    });
}

function watchBuild(entryUrl: string, fetcher: typeof fetch): () => void {
    const check = throttleCheck(
        () => isNewerBuildDeployed(entryUrl, fetcher),
        clock,
    );

    return watchForNewBuild(check, () => update({ updateAvailable: true }));
}

/** Call once from the app entry (never from the public request link); returns a function that stops listening. */
export function startPwaStatus({
    entryUrl,
    reload,
    fetcher = (...args) => fetch(...args),
    now = Date.now,
}: PwaStatusOptions): () => void {
    reloadPage = reload ?? reloadPage;
    clock = now;
    window.addEventListener('beforeinstallprompt', onInstallPrompt);
    window.addEventListener('appinstalled', onInstalled);
    update({
        ...loadDismissals(),
        ios: isIosDevice(navigator.userAgent, navigator.maxTouchPoints),
        installed: isStandaloneDisplay(),
    });

    const stopWatching = entryUrl ? watchBuild(entryUrl, fetcher) : undefined;

    return () => {
        window.removeEventListener('beforeinstallprompt', onInstallPrompt);
        window.removeEventListener('appinstalled', onInstalled);
        stopWatching?.();
    };
}
