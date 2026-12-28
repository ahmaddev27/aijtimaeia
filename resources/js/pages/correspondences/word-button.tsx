import { WordDownloadButton } from '@/components/word-download-button';
import { word } from '@/routes/correspondences';

/** The letter as a Word file, to be changed or printed from Word. */
export function WordButton({ letterId }: { letterId: number }) {
    return <WordDownloadButton href={word(letterId).url} />;
}
