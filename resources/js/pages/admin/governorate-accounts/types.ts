export type AccountStatus = 'none' | 'active' | 'inactive';

export type GovernorateAccount = {
    id: number;
    name: string;
    username: string;
    must_change_password: boolean;
    two_factor_enabled: boolean;
    last_login_at: string | null;
};

export type GovernorateRow = {
    governorate_id: number;
    governorate: string;
    status: AccountStatus;
    account: GovernorateAccount | null;
};

export type AccountAction =
    | 'resetPassword'
    | 'resetTwoFactor'
    | 'activate'
    | 'deactivate';

export const STATUS_LABELS: Record<AccountStatus, string> = {
    none: 'بدون حساب',
    active: 'فعّال',
    inactive: 'معطّل',
};

export const STATUS_VARIANTS = {
    none: 'neutral',
    active: 'success',
    inactive: 'danger',
} as const satisfies Record<AccountStatus, string>;
