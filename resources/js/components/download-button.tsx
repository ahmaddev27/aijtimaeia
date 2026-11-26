import { useEffect, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';

/** The server streams the file and sends no event when the browser starts saving it, so the
 * button stays busy for a short fallback period. That blocks double clicks without a stuck state. */
export const DOWNLOAD_BUSY_MS = 4000;

type Props = Omit<ComponentProps<typeof Button>, 'onClick' | 'asChild'> & {
    href: string;
    /** Opens the file in a new tab, for a PDF that the browser shows inline. */
    newTab?: boolean;
};

export function DownloadButton({ href, newTab = false, children, ...props }: Props) {
    const [busy, setBusy] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const start = () => {
        if (busy) {
            return;
        }

        setBusy(true);
        timer.current = setTimeout(() => setBusy(false), DOWNLOAD_BUSY_MS);

        if (newTab) {
            window.open(href, '_blank', 'noopener');
        } else {
            window.location.assign(href);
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
