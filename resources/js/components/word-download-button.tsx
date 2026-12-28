import type { ComponentProps } from 'react';
import { DownloadButton } from '@/components/download-button';
import { actionIcons } from '@/lib/action-icons';

type Props = {
    href: string;
    size?: ComponentProps<typeof DownloadButton>['size'];
};

/** A letter as a Word file, to be changed or printed from Word. */
export function WordDownloadButton({ href, size }: Props) {
    return (
        <DownloadButton
            variant="outline"
            size={size}
            className="min-h-11"
            icon={actionIcons.downloadWord}
            href={href}
        >
            تحميل Word
        </DownloadButton>
    );
}
