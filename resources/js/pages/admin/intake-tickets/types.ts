export type OverviewRow = {
    id: number;
    name: string;
    intake_open: boolean;
    generated: number;
    active: number;
    used: number;
    expired: number;
    revoked: number;
    /** How many more this user may generate; null when only the size of one request limits them. */
    allowance: number | null;
};

export type BatchRow = {
    id: number;
    governorate_id: number;
    governorate: string;
    count: number;
    used: number;
    remaining: number;
    created_by: string | null;
    created_at: string;
};

export type TicketStatusValue = 'active' | 'expired' | 'used' | 'revoked';

export type Ticket = {
    id: number;
    governorate_id: number;
    status: { value: TicketStatusValue; label: string };
    expires_at: string;
    used_at: string | null;
    revoked_at: string | null;
    failed_attempts: number;
    note: string | null;
};

export type Option = { value: string; label: string };

export type TicketFilters = {
    governorate_id: number | null;
    status: string | null;
    code: string | null;
    batch_id: number | null;
};

export type TicketPage = {
    data: Ticket[];
    meta: { links: { url: string | null; label: string; active: boolean }[] };
};
