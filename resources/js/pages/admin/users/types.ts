export type RoleOption = { name: string; label: string; grantable?: boolean };

export type ManagedUser = {
    id: number;
    name: string;
    username: string;
    is_active: boolean;
    two_factor_exempt: boolean;
    two_factor_enabled: boolean;
    must_change_password: boolean;
    last_login_at: string | null;
    governorate_id: number | null;
    roles: RoleOption[];
};

export type GovernorateOption = { id: number; name: string };

export type PermissionGroup = {
    label: string;
    permissions: { name: string; label: string }[];
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type UserFilters = {
    search?: string;
    role?: string;
    status?: string;
    governorate_id?: string;
};
