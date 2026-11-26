import type { ReactNode } from 'react';
import { LtrText } from '@/components/ltr-text';

const EMPTY = '—';

/** Columns whose value is an ID, a phone or a date: they keep their order inside RTL text. */
export const LTR_COLUMNS = [
    'national_id',
    'phone_primary',
    'phone_secondary',
    'birth_date',
] as const;

/** The cell of a column: the LTR ones are isolated, the rest is plain text. */
export function columnCell(key: string, value: unknown): ReactNode {
    const text = cellValue(value);

    return (LTR_COLUMNS as readonly string[]).includes(key) &&
        text !== EMPTY ? (
        <LtrText>{text}</LtrText>
    ) : (
        text
    );
}

/** Text shown for one cell. */
export function cellValue(value: unknown): ReactNode {
    if (value === null || value === undefined || value === '') {
        return EMPTY;
    }

    if (typeof value === 'boolean') {
        return value ? 'نعم' : 'لا';
    }

    if (typeof value === 'object' && 'label' in value) {
        return String((value as { label: unknown }).label);
    }

    return String(value);
}
