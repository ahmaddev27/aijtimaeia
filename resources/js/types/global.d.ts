import type { RowData, TableFeatures } from '@tanstack/react-table';
import type { Auth } from '@/types/auth';
import type { Flash } from '@/types/ui';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            flash: Flash;
            sidebarOpen: boolean;
            /** Unopened letters from the governorates; null when the user cannot see them. */
            incomingLetters: number | null;
            [key: string]: unknown;
        };
    }
}

declare module '@tanstack/react-table' {
    // Plain-text field label, used by the mobile cards when `header` is not a string.
    /* eslint-disable @typescript-eslint/no-unused-vars -- type parameters must match the library declaration */
    interface ColumnMeta<
        TFeatures extends TableFeatures,
        TData extends RowData,
        TValue,
    > {
        label?: string;
    }
    /* eslint-enable @typescript-eslint/no-unused-vars */
}
