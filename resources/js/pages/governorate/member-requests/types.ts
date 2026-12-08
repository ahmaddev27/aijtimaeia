export type RequestStatus = 'pending' | 'approved' | 'rejected';

export type MemberRequestRow = {
    id: number;
    full_name: string;
    phone: string | null;
    family_size: number;
    status: RequestStatus;
    status_label: string;
    created_at: string;
};

export type Paged<T> = {
    data: T[];
    page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

export type RequestFilters = {
    status?: string;
    date_from?: string;
    date_to?: string;
    q?: string;
};

export type MemberRequestDetail = MemberRequestRow & {
    national_id: string | null;
    region: string | null;
    gender_label: string | null;
    birth_date: string | null;
    marital_status_label: string | null;
    address: string | null;
    task_title: string | null;
    housing_type_label: string | null;
    housing_condition: string | null;
    rent_amount: string | null;
    rent_currency: 'USD' | 'ILS' | null;
    case_description: string | null;
    rejection_reason: string | null;
    reviewed_at: string | null;
};
