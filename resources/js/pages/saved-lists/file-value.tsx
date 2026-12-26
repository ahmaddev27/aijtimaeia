import { LtrText } from '@/components/ltr-text';

/** An ID, phone or date as the file wrote it: its groups keep their order. */
export function FileNumber({ value }: { value: string | null }) {
    return value ? <LtrText>{value}</LtrText> : '—';
}
