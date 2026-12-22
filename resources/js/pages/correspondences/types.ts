export type Paging = {
    page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

export type CorrespondenceRow = {
    id: number;
    number: string;
    date: string | null;
    kind: 'individual' | 'group';
    kind_label: string;
    governorate: string | null;
    currency_label: string;
    total_text: string;
    studies_count: number;
};

export type Candidate = {
    id: number;
    number: string;
    date: string | null;
    name: string | null;
    national_id: string | null;
    phone: string | null;
    /** The study's governorate: a letter may mix several, so each row says its own. */
    governorate: string | null;
    amount_text: string;
};

export type Option = { value: string; label: string };
