import { useCallback, useEffect, useRef, useState } from 'react';
import { AppAlert } from '@/components/app-alert';
import { CardSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import { listErrorMessage } from '@/lib/saved-lists';

/** A dialog of a row hugs the bottom of a phone and scrolls on its own. */
export const ROW_DIALOG_CLASS =
    'max-h-[calc(100dvh-2rem)] overflow-y-auto max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-b-none sm:max-w-2xl';

/** The one writing request of a dialog: it stays busy until the answer, so nothing is sent twice. */
export function useRowWrite(onDone: () => void) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const options = {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            setBusy(true);
            setError(null);
        },
        onFinish: () => setBusy(false),
        onSuccess: onDone,
        onError: (errors: Record<string, string>) =>
            setError(Object.values(errors)[0] ?? null),
    };

    return { busy, error, options };
}

/** The pressed button may be far below: a refusal brings itself into view. */
export function WriteError({ message }: { message: string }) {
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        box.current?.scrollIntoView({ block: 'nearest' });
    }, [message]);

    return (
        <div ref={box}>
            <AppAlert tone="error">{message}</AppAlert>
        </div>
    );
}

/** What a dialog reads when it opens. `load` must keep its identity between renders. */
export function useLoaded<T>(load: () => Promise<T>) {
    const [data, setData] = useState<T | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        let current = true;

        load().then(
            (found) => current && setData(found),
            (thrown: unknown) => current && setError(listErrorMessage(thrown)),
        );

        return () => {
            current = false;
        };
    }, [load, attempt]);

    const retry = useCallback(() => {
        setError(null);
        setAttempt((before) => before + 1);
    }, []);

    return { data, error, retry };
}

/** The wait for what a dialog reads, or why it did not come. */
export function Loading({
    label,
    error,
    onRetry,
}: {
    label: string;
    error: string | null;
    onRetry: () => void;
}) {
    if (error) {
        return (
            <div className="space-y-2">
                <AppAlert tone="error">{error}</AppAlert>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    icon={actionIcons.apply}
                    onClick={onRetry}
                >
                    حاول مرة أخرى
                </Button>
            </div>
        );
    }

    return (
        <div role="status">
            <span className="sr-only">{label}</span>
            <CardSkeleton />
        </div>
    );
}
