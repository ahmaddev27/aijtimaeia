import type { NamedItem, PersonFields } from '@/lib/case-study';
import { postLookup } from '@/lib/case-study';
import { closeNames as closeNamesRoute } from '@/routes/case-studies';

export type CloseName = {
    id: number;
    full_name: string;
    national_id: string | null;
    phone_primary: string | null;
    governorate_id: number | null;
    /** Sent by searches of pages that do not hold the governorate list. */
    governorate?: string | null;
    relation: 'same' | 'close';
    relation_label: string;
};

export type TypedDifference = keyof PersonFields;

export async function fetchCloseNames(
    name: string,
    signal?: AbortSignal,
): Promise<CloseName[]> {
    const answer = await postLookup<{ names: CloseName[] }>(
        closeNamesRoute.url(),
        { name },
        signal,
    );

    return answer.names;
}

/** Two whole words of two letters or more; the server checks it again. */
export function searchableName(name: string): boolean {
    return name.split(/\s+/).filter((word) => word.length >= 2).length >= 2;
}

/** A place only means something inside its parent, so a child follows the parent's difference. */
const PARENTS: Partial<Record<TypedDifference, TypedDifference>> = {
    sector_id: 'governorate_id',
    region_id: 'sector_id',
};

const plain = (value: string | number | null) =>
    String(value ?? '')
        .trim()
        .replace(/\s+/g, ' ');

/**
 * A chosen person keeps every stored value; what was typed fills the empty ones, and what disagrees is listed so
 * nothing typed disappears without a word.
 */
export function mergeTyped(
    stored: PersonFields,
    typed: PersonFields,
): { person: PersonFields; differences: TypedDifference[] } {
    const person: PersonFields = { ...stored };
    const differences: TypedDifference[] = [];

    for (const key of Object.keys(stored) as TypedDifference[]) {
        const value = plain(typed[key]);
        const parent = PARENTS[key];
        const otherParent =
            parent !== undefined && differences.includes(parent);

        if (value === '' || value === plain(stored[key])) {
            continue;
        }

        if (otherParent || key === 'national_id' || plain(stored[key]) !== '') {
            differences.push(key);
        } else {
            Object.assign(person, { [key]: typed[key] });
        }
    }

    return { person, differences };
}

/**
 * The national id is never changed from this form, and a short or half typed name must not replace the full one along
 * with the rest: the name is taken only by its own action.
 */
const NOT_IN_BULK: TypedDifference[] = ['national_id', 'full_name'];

export const takenInBulk = (key: TypedDifference) => !NOT_IN_BULK.includes(key);

/** Puts the differing typed values into the form. */
export function applyTyped(
    current: PersonFields,
    typed: PersonFields,
    differences: TypedDifference[],
): PersonFields {
    const keys = new Set(differences.filter(takenInBulk));

    if (keys.has('governorate_id')) {
        keys.add('sector_id');
    }

    if (keys.has('sector_id')) {
        keys.add('region_id');
    }

    return [...keys].reduce(
        (person, key) => ({ ...person, [key]: typed[key] }),
        current,
    );
}

export const nameOfItem = (items: NamedItem[], id: number | null) =>
    items.find((item) => item.id === id)?.name ?? '';
