/** What the user waved away on this device. Flags and timestamps only: browser storage holds no personal data. */
export type PwaDismissals = {
    installSnoozedUntil: number;
    iosHintSeen: boolean;
    installAnnounced: boolean;
};

export const DISMISSALS_KEY = 'pwa-widget:v1';

export const NO_DISMISSALS: PwaDismissals = {
    installSnoozedUntil: 0,
    iosHintSeen: false,
    installAnnounced: false,
};

export function loadDismissals(): PwaDismissals {
    try {
        const raw = window.localStorage.getItem(DISMISSALS_KEY);
        const stored = JSON.parse(raw ?? '{}') as Partial<PwaDismissals> | null;

        return {
            installSnoozedUntil: Number(stored?.installSnoozedUntil) || 0,
            iosHintSeen: stored?.iosHintSeen === true,
            installAnnounced: stored?.installAnnounced === true,
        };
    } catch {
        return NO_DISMISSALS;
    }
}

export function saveDismissals(dismissals: PwaDismissals): void {
    try {
        window.localStorage.setItem(
            DISMISSALS_KEY,
            JSON.stringify(dismissals),
        );
    } catch {
        // Private mode or a full quota: the choice still holds for this page.
    }
}
