import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { toast } from '@/hooks/use-toast';
import { fetchDownload, saveBlob } from '@/lib/download';

/** A new-tab download sends no event when the browser starts saving, so the button stays busy for a short
 * fallback period. That blocks double clicks without a stuck state. */
export const DOWNLOAD_BUSY_MS = 4000;

/**
 * A phone or tablet with no fine pointer: iOS Safari and an installed web app block or lose a blank tab, so the file is
 * saved in place there. A laptop with a touch screen and a mouse or trackpad has a fine pointer and keeps the new tab.
 */
export function isTouchDevice(): boolean {
    return (
        typeof window.matchMedia === 'function' &&
        !window.matchMedia('(any-pointer: fine)').matches
    );
}

/**
 * Reads the file in the background and saves it: a refusal shows a message and the page stays, where navigating the
 * window to the address would replace it with the raw error page. It never rejects.
 */
export async function saveDownload(href: string): Promise<void> {
    try {
        const result = await fetchDownload(href);

        if (result.ok) {
            saveBlob(result.blob, result.filename);

            return;
        }

        toast.error(result.message);

        // A restored «تذكرني» session confirms the password once; the server brings the user back to this page.
        if (result.confirmUrl) {
            router.visit(result.confirmUrl);
        }
    } catch {
        toast.error('تعذّر الاتصال، حاول مرة أخرى.');
    }
}

type Props = Omit<ComponentProps<typeof Button>, 'onClick' | 'asChild'> & {
    href: string;
    /** Opens the file in a new tab, for a PDF that the browser shows inline. A touch device saves it in place instead. */
    newTab?: boolean;
};

export function DownloadButton({ href, newTab = false, children, ...props }: Props) {
    const [busy, setBusy] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const save = () => saveDownload(href).finally(() => setBusy(false));

    const start = () => {
        if (busy) {
            return;
        }

        setBusy(true);

        if (newTab && !isTouchDevice()) {
            // A new tab shows an error in its own page, so the one the user works in is never replaced.
            timer.current = setTimeout(() => setBusy(false), DOWNLOAD_BUSY_MS);
            window.open(href, '_blank', 'noopener');
        } else {
            void save();
        }
    };

    return (
        <Button
            // button-icon-allow: the caller passes its icon in props
            type="button"
            loading={busy}
            onClick={start}
            {...props}
        >
            {children}
        </Button>
    );
}
