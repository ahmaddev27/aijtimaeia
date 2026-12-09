import { useEffect, useRef, useSyncExternalStore } from 'react';
import { isTouchDevice } from '@/components/download-button';
import { toast } from '@/hooks/use-toast';
import { fetchDownload, saveBlob } from '@/lib/download';
import { pdf } from '@/routes/correspondences';

const onNever = () => () => {};

/**
 * Downloads the PDF of a letter that was just created, once per id. The file is read in the background, so a
 * refusal shows a message and the page stays.
 *
 * A touch device (iOS Safari in particular) may block a download that no tap started, so there nothing is downloaded
 * and the hook returns true: the page shows a button that the user taps instead.
 */
export function useAutoDownload(id: number | null | undefined): boolean {
    const started = useRef<number | null>(null);
    // The server renders without a screen, so it answers false and the browser re-reads it after hydration.
    const touch = useSyncExternalStore(onNever, isTouchDevice, () => false);

    useEffect(() => {
        if (typeof id !== 'number' || started.current === id) {
            return;
        }

        started.current = id;

        // Read here, not from `touch`: while hydrating that still holds the server's answer.
        if (isTouchDevice()) {
            return;
        }

        fetchDownload(pdf(id).url)
            .then((result) => {
                if (result.ok) {
                    saveBlob(result.blob, result.filename);
                } else {
                    toast.error(result.message);
                }
            })
            .catch(() => toast.error('تعذّر الاتصال، حاول مرة أخرى.'));
    }, [id]);

    return touch && typeof id === 'number';
}
