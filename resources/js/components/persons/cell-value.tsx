import type { ReactNode } from 'react';

const EMPTY = '—';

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
