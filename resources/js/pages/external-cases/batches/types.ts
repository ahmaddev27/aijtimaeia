export type CurrencyTotal = {
    currency: string;
    currency_label: string;
    total: string;
    text: string;
};

export type BatchHeader = {
    id: number;
    number: string;
    governorate: string | null;
    created_by: string | null;
    created_at: string | null;
    cases_count: number;
    totals: CurrencyTotal[];
};

export type Paging = {
    page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};
