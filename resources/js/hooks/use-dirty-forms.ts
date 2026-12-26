import { useSyncExternalStore } from 'react';

let dirtyForms = 0;
const listeners = new Set<() => void>();

function change(delta: number): void {
    dirtyForms += delta;
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

/** A guarded form reports unsaved input; call the returned function when it is saved or left. */
export function markFormDirty(): () => void {
    change(1);

    return () => change(-1);
}

export function useHasDirtyForm(): boolean {
    return useSyncExternalStore(
        subscribe,
        () => dirtyForms > 0,
        () => false,
    );
}
