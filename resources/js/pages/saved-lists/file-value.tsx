import { LtrText } from '@/components/ltr-text';

/** An ID, phone or date as the file wrote it: its groups keep their order, and so do words written in its place. */
export function FileNumber({ value }: { value: string | null }) {
    if (!value) {
        return '—';
    }

    return /\p{L}/u.test(value) ? value : <LtrText>{value}</LtrText>;
}
