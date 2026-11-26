export type Option = { value: string; label: string };

export type DataReviewItem = {
    id: number;
    type: Option;
    status: Option;
    field: string | null;
    field_label: string | null;
    existing_value: string | null;
    incoming_value: string | null;
    existing_source: string | null;
    incoming_source: string | null;
    person: { id: number; name: string } | null;
    resolution: string | null;
    resolution_note: string | null;
    resolved_at: string | null;
};

export type ReviewFilters = {
    status: string;
    type: string | null;
    field: string | null;
    person?: number | null;
};

export type ReviewOptions = {
    statuses: Option[];
    types: Option[];
    resolutions: Option[];
    fields: Option[];
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};
