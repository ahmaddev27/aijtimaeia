import type { Option } from '@/lib/case-study';

export type SpouseRow = {
    full_name: string;
    national_id: string;
    is_alive: string;
};

export type ChildRow = {
    full_name: string;
    gender: string;
    birth_date: string;
    health_status: string;
};

/** The fields of the public and the staff form (the server's names); '' is «empty». */
export type MartyrFormValues = {
    full_name: string;
    birth_date: string;
    martyrdom_date: string;
    gender: string;
    marital_status: string;
    is_employed: string;
    employer: string;
    job_title: string;
    salary: string;
    salary_currency: string;
    spouses: SpouseRow[];
    children: ChildRow[];
    governorate_id: string;
    rank: string;
    rank_other: string;
    org_area: string;
    agent_name: string;
    agent_relation: string;
    agent_national_id: string;
    agent_phone: string;
    agent_phone_alt: string;
    housing_status: string;
    address: string;
    before_governorate_id: string;
    before_area: string;
    family_governorate_id: string;
    family_area: string;
    info_source: string;
};

export type ScalarField = Exclude<
    keyof MartyrFormValues,
    'spouses' | 'children'
>;

export type MartyrOptions = {
    genders: Option[];
    marital_statuses: Option[];
    currencies: Option[];
    governorates: Option[];
    ranks: Option[];
    health_statuses: Option[];
    housing_statuses: Option[];
    info_sources: Option[];
};

export type FormErrors = Partial<Record<string, string>>;

/** What every field section needs from the page that owns the form. */
export type MartyrFormApi = {
    values: MartyrFormValues;
    errors: FormErrors;
    options: MartyrOptions;
    /** Staff may save a partial record, so only the name is starred for them. */
    staff: boolean;
    change: <K extends keyof MartyrFormValues>(
        key: K,
        value: MartyrFormValues[K],
    ) => void;
};
