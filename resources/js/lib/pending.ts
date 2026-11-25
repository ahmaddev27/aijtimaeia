export type PendingRow = {
    id: number;
    number: string;
    person_name: string;
    amount: string;
    currency: { value: string; label: string; symbol: string };
    governorate: string | null;
    creator: string | null;
    created_on: string;
    href: string | null;
};

export type PendingPage = {
    data: PendingRow[];
    total: number;
    current_page: number;
    per_page: number;
    last_page: number;
};

export type PendingFilters = {
    governorate_id?: string | number;
    currency?: string;
    created_by?: string | number;
    from?: string;
    to?: string;
};

export type PendingOption = { value: string; label: string };

export type PendingOptions = {
    governorates: PendingOption[];
    currencies: PendingOption[];
    creators: PendingOption[];
};

/** Drops the empty filters so the URL carries only what is in use. */
export function cleanQuery(
    values: Record<string, string | number | undefined | null>,
): Record<string, string | number> {
    return Object.fromEntries(
        Object.entries(values).filter(
            ([, value]) => value !== undefined && value !== null && value !== '',
        ),
    ) as Record<string, string | number>;
}
