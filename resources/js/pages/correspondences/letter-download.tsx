import { AppAlert } from '@/components/app-alert';
import { DownloadButton } from '@/components/download-button';
import { actionIcons } from '@/lib/action-icons';
import { pdf } from '@/routes/correspondences';
import { useAutoDownload } from './auto-download';

/**
 * Starts the download of a letter that was just created. On a desktop it saves the file at once; on a touch device it
 * shows this notice instead, because the tap on its button is what lets iOS Safari save the file.
 */
export function LetterDownload({ id }: { id: number | null | undefined }) {
    const needsTap = useAutoDownload(id);

    if (!needsTap || typeof id !== 'number') {
        return null;
    }

    return (
        <AppAlert tone="success" title="تم إنشاء الكتاب">
            <div className="mt-2 flex flex-col gap-2">
                <span>اضغط الزر لتحميل الكتاب على جهازك.</span>
                <DownloadButton
                    href={pdf(id).url}
                    icon={actionIcons.downloadPdf}
                    className="min-h-11 w-fit"
                >
                    تحميل الكتاب
                </DownloadButton>
            </div>
        </AppAlert>
    );
}
