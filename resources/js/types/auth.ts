export type User = {
    id: number;
    name: string;
    username: string;
    email: string | null;
    avatar?: string;
    must_change_password: boolean;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    permissions: string[];
};

export type TwoFactorSetupData = {
    src: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
