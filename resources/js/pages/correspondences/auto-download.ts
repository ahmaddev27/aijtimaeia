import { useEffect, useRef } from 'react';
import { toast } from '@/hooks/use-toast';
import { fetchDownload, saveBlob } from '@/lib/download';
import { pdf } from '@/routes/correspondences';

/**
 * Downloads the PDF of a letter that was just created, once per id. The file is read in the background, so a
 * refusal shows a message and the page stays.
 */
export function useAutoDownload(id: number | null | undefined) {
    const started = useRef<number | null>(null);

    useEffect(() => {
        if (typeof id !== 'number' || started.current === id) {
            return;
        }

        started.current = id;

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
}
