import { usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useSyncExternalStore } from 'react';

export type ToastTone = 'success' | 'error' | 'info';

export type ToastAction = {
    label: string;
    icon: LucideIcon;
    onSelect: () => void;
};

/** A notice may carry one button and stay longer than a flash message. */
type NoticeOptions = { action?: ToastAction; duration?: number };

export type ToastItem = NoticeOptions & {
    id: number;
    tone: ToastTone;
    message: string;
};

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
    notice: (message: string, options: NoticeOptions) =>
        push('info', message, options),
    dismiss: (id: number) => emit(items.filter((item) => item.id !== id)),
    clear: () => emit([]),
};

function push(
    tone: ToastTone,
    message: string,
    options: NoticeOptions = {},
): number {
    const id = nextId++;

    emit([...items, { id, tone, message, ...options }]);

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

/**
 * `id` is new on every response that flashes something. Inertia 3 keeps the old object for props that are deeply
 * equal, so two equal messages in a row are told apart by their id, not by the object.
 */
type FlashLike = {
    id?: string | null;
    status: string | null;
    error?: string | null;
};

const isNewFlash = (flash: FlashLike, lastShownId: string | null) =>
    Boolean(flash.id) && flash.id !== lastShownId;

/** The message to show for a response's flash, or null when it was already shown or is empty. */
export function nextFlashMessage(
    flash: FlashLike | undefined,
    lastShownId: string | null,
): string | null {
    return flash?.status && isNewFlash(flash, lastShownId)
        ? flash.status
        : null;
}

/** The error message to show for a response's flash, or null when it was already shown or is empty. */
export function nextFlashError(
    flash: FlashLike | undefined,
    lastShownId: string | null,
): string | null {
    return flash?.error && isNewFlash(flash, lastShownId)
        ? flash.error
        : null;
}

/** Shows the server's Arabic flash message once per response that carries it. */
export function useFlashToast(): void {
    const { flash } = usePage().props;
    const lastShownId = useRef<string | null>(null);

    useEffect(() => {
        const message = nextFlashMessage(flash, lastShownId.current);
        const error = nextFlashError(flash, lastShownId.current);

        if (message) {
            toast.success(message);
        }

        if (error) {
            toast.error(error);
        }

        if (message || error) {
            lastShownId.current = flash?.id ?? null;
        }
    }, [flash]);
}
