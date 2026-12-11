export type AccountType = 'staff' | 'governorate';

export type User = {
    id: number;
    name: string;
    username: string;
    avatar?: string;
    account_type: AccountType;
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
