export type RoleOption = { name: string; label: string };

export type ManagedUser = {
    id: number;
    name: string;
    username: string;
    is_active: boolean;
    two_factor_exempt: boolean;
    two_factor_enabled: boolean;
    must_change_password: boolean;
    last_login_at: string | null;
    roles: RoleOption[];
};

export type PermissionGroup = {
    label: string;
    permissions: { name: string; label: string }[];
};

export type PermissionSource = { type: 'role' | 'direct'; label: string };

export type EffectivePermission = {
    name: string;
    label: string;
    group: string;
    sources: PermissionSource[];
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
};
