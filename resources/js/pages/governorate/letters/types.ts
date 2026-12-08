export type { Paged } from '@/pages/governorate/member-requests/types';

export type LetterRow = {
    id: number;
    number: string;
    letter_date: string;
    governorate: string;
    account_name: string;
    requests_count: number;
    created_at: string;
};

export type LetterName = {
    serial: number;
    request_id: number;
    name: string;
    national_id: string | null;
    phone: string | null;
    region: string | null;
    summary: string | null;
};

export type LetterDetail = LetterRow & {
    note: string | null;
    names: LetterName[];
};

/** An approved request that is not in a letter yet: what the governorate may still send. */
export type SendableRequest = {
    id: number;
    full_name: string;
    phone: string | null;
    family_size: number;
    created_at: string;
};

/** The server rejects a letter with more requests than this. */
export const MAX_LETTER_REQUESTS = 100;
export const NOTE_MAX = 1000;
