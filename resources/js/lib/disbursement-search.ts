export type SearchRow = {
    id: number;
    person_name: string;
    national_id: string;
    number: string;
    letter_date: string;
    amount: string | null;
    currency: { value: string; label: string } | null;
    status: { value: string; label: string };
    href: string;
};

export type SearchResults = {
    data: SearchRow[];
    total: number;
    current_page: number;
    per_page: number;
    last_page: number;
};

/** Keeps digits, letters, spaces and the slash; everything else the box never needs. */
export function cleanSearchInput(value: string): string {
    return value.replace(/[^\p{L}\p{N}\s/]/gu, '');
}

export function emptyTitle(kind: string): string {
    return kind === 'outgoing_number'
        ? 'لا توجد دراسة بهذا الرقم'
        : 'لا توجد دراسات مطابقة';
}
