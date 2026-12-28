import { DownloadButton } from '@/components/download-button';
import { actionIcons } from '@/lib/action-icons';
import { word } from '@/routes/correspondences';

/** The letter as a Word file, to be changed or printed from Word. */
export function WordButton({ letterId }: { letterId: number }) {
    return (
        <DownloadButton
            variant="outline"
            className="min-h-11"
            icon={actionIcons.downloadWord}
            href={word(letterId).url}
        >
            تحميل Word
        </DownloadButton>
    );
}
