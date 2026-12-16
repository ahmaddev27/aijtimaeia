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

/** The committee's answer to a proposed amount, worked out from the study; «label» is the sentence to show. */
export type LetterResult = {
    status: 'pending' | 'approved' | 'changed' | 'rejected';
    label: string;
};

export type LetterName = {
    serial: number;
    request_id: number;
    name: string;
    national_id: string | null;
    phone: string | null;
    region: string | null;
    summary: string | null;
    /** The amount the governorate proposed; null on a letter sent before proposals existed. */
    proposed?: { amount: string; currency_label: string } | null;
    /** The study the request made, only for a committee viewer who may open studies. */
    study_id?: number | null;
    /** The committee's answer, on the governorate's own page. */
    result?: LetterResult | null;
};

export type LetterDetail = LetterRow & {
    note: string | null;
    /** One total per currency, «450 شيكل»; empty for a letter without proposals. */
    proposed_totals?: string[];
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
