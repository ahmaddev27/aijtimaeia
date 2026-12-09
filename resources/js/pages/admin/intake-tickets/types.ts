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
    created_by_id: number | null;
    created_by: string | null;
    created_at: string;
};

export type TicketStatusValue = 'active' | 'expired' | 'used' | 'revoked';

export type TicketPerson = { name: string; national_id: string | null };

export type Ticket = {
    id: number;
    governorate_id: number;
    batch_id: number | null;
    status: { value: TicketStatusValue; label: string };
    expires_at: string;
    generated: { by: string | null; at: string | null };
    /** `person` is null for a user who may not see persons. */
    used: {
        at: string;
        request_id: number | null;
        person: TicketPerson | null;
    } | null;
    revoked: { by: string | null; at: string } | null;
    failed_attempts: number;
    last_failed_at: string | null;
    note: string | null;
};

export type TimelineKind =
    | 'generated'
    | 'viewed'
    | 'note_changed'
    | 'failed_attempts'
    | 'used'
    | 'revoked';

export type TimelineItem = {
    kind: TimelineKind;
    label: string;
    at: string | null;
    by: string | null;
    detail: string | null;
};

export type Option = { value: string; label: string };

export type TicketFilters = {
    governorate_id: number | null;
    status: string | null;
    code: string | null;
    batch_id: number | null;
    person: string | null;
    created_by: number | null;
    used_from: string | null;
    used_to: string | null;
};

export type TicketPage = {
    data: Ticket[];
    meta: { links: { url: string | null; label: string; active: boolean }[] };
};
