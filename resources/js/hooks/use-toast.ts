import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useSyncExternalStore } from 'react';

export type ToastTone = 'success' | 'error';

export type ToastItem = { id: number; tone: ToastTone; message: string };

type Listener = () => void;

let items: ToastItem[] = [];
let nextId = 1;
const listeners = new Set<Listener>();

const emit = (next: ToastItem[]) => {
    items = next;
    listeners.forEach((listener) => listener());
};

const subscribe = (listener: Listener) => {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
};

export const toast = {
    success: (message: string) => push('success', message),
    error: (message: string) => push('error', message),
    dismiss: (id: number) => emit(items.filter((item) => item.id !== id)),
    clear: () => emit([]),
};

function push(tone: ToastTone, message: string): number {
    const id = nextId++;

    emit([...items, { id, tone, message }]);

    return id;
}

export function useToasts(): ToastItem[] {
    return useSyncExternalStore(
        subscribe,
        () => items,
        () => items,
    );
}

export const TOAST_DURATION_MS = 5000;

/** Dismisses the toast after the delay; returns a function that cancels the timer. */
export function startDismissTimer(
    id: number,
    delay: number = TOAST_DURATION_MS,
): () => void {
    const timer = setTimeout(() => toast.dismiss(id), delay);

    return () => clearTimeout(timer);
}

type FlashLike = { status: string | null; error?: string | null };

/** The message to show for a response's flash, or null when it was already shown or is empty. */
export function nextFlashMessage(
    flash: FlashLike | undefined,
    lastShown: unknown,
): string | null {
    return flash?.status && flash !== lastShown ? flash.status : null;
}

/** The error message to show for a response's flash, or null when it was already shown or is empty. */
export function nextFlashError(
    flash: FlashLike | undefined,
    lastShown: unknown,
): string | null {
    return flash?.error && flash !== lastShown ? flash.error : null;
}

/** Shows the server's Arabic flash message once per response that carries it. */
export function useFlashToast(): void {
    const { flash } = usePage().props;
    const lastShown = useRef<unknown>(null);

    useEffect(() => {
        const message = nextFlashMessage(flash, lastShown.current);
        const error = nextFlashError(flash, lastShown.current);

        if (message) {
            toast.success(message);
        }

        if (error) {
            toast.error(error);
        }

        if (message || error) {
            lastShown.current = flash;
        }
    }, [flash]);
}
