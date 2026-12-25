import { useSyncExternalStore } from 'react';
import {
    getPwaSnapshot,
    getServerPwaSnapshot,
    subscribePwaStatus,
} from '@/lib/pwa-status';
import type { PwaSnapshot } from '@/lib/pwa-status';

export function usePwaStatus(): PwaSnapshot {
    return useSyncExternalStore(
        subscribePwaStatus,
        getPwaSnapshot,
        getServerPwaSnapshot,
    );
}
