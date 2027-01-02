export type LinkStatus = { value: string; label: string };

export type MartyrRow = {
    id: number;
    national_id: string | null;
    id_problem: string | null;
    full_name: string;
    governorate: string | null;
    rank: string | null;
    martyrdom_date: string | null;
    agent_name: string | null;
    agent_phone: string | null;
    link_status: LinkStatus;
    updated_at: string | null;
};

export type DetailRows = {
    title: string;
    rows: { label: string; value: string | null }[];
};

export type Spouse = {
    full_name: string;
    national_id: string | null;
    is_alive: string | null;
};

export type Child = {
    full_name: string;
    gender: string | null;
    birth_date: string | null;
    health_status: string | null;
};

export type Family = { spouses: Spouse[]; children: Child[] };

export type MartyrDetail = Family & {
    id: number;
    national_id: string | null;
    id_problem: string | null;
    link_status: LinkStatus;
    import_note: string | null;
    sections: DetailRows[];
};

export type PendingUpdate = Family & {
    id: number;
    submitted_at: string | null;
    changes: {
        label: string;
        before: string | null;
        after: string | null;
    }[];
    family_changed: boolean;
};

export type UpdateHistory = {
    id: number;
    status: { value: string; label: string };
    submitted_at: string | null;
    reviewed_at: string | null;
    reviewer: string | null;
    note: string | null;
};
