export type OverviewRow = {
    id: number;
    name: string;
    intake_open: boolean;
    quota: number;
    generated: number;
    remaining: number;
    active: number;
    used: number;
    expired: number;
    revoked: number;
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
};

export type TicketPage = {
    data: Ticket[];
    meta: { links: { url: string | null; label: string; active: boolean }[] };
};
