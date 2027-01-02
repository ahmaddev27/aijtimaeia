import type {
    ChildRow,
    MartyrFormValues,
    ScalarField,
    SpouseRow,
} from './types';

export const MAX_CHILDREN = 25;
export const MAX_SPOUSES = 4;

export const MARTYR_LIMITS = {
    name: 150,
    relation: 60,
    nationalId: 9,
    phone: 20,
    address: 255,
    salary: 12,
} as const;

export const EMPTY_CHILD: ChildRow = {
    full_name: '',
    gender: '',
    birth_date: '',
    health_status: '',
};

export const EMPTY_SPOUSE: SpouseRow = {
    full_name: '',
    national_id: '',
    is_alive: '',
};

export const EMPTY_MARTYR: MartyrFormValues = {
    full_name: '',
    birth_date: '',
    martyrdom_date: '',
    gender: '',
    marital_status: '',
    is_employed: '',
    employer: '',
    job_title: '',
    salary: '',
    salary_currency: '',
    spouses: [],
    children: [],
    governorate_id: '',
    rank: '',
    rank_other: '',
    org_area: '',
    agent_name: '',
    agent_relation: '',
    agent_national_id: '',
    agent_phone: '',
    agent_phone_alt: '',
    housing_status: '',
    address: '',
    before_governorate_id: '',
    before_area: '',
    family_governorate_id: '',
    family_area: '',
    info_source: '',
};

const ALWAYS_REQUIRED: ScalarField[] = [
    'full_name',
    'birth_date',
    'martyrdom_date',
    'gender',
    'marital_status',
    'is_employed',
    'governorate_id',
    'rank',
    'agent_name',
    'agent_relation',
    'agent_phone',
    'housing_status',
    'address',
    'before_governorate_id',
    'before_area',
    'family_governorate_id',
    'family_area',
    'info_source',
];

const EMPLOYMENT: ScalarField[] = [
    'employer',
    'job_title',
    'salary',
    'salary_currency',
];

export const isEmployed = (values: MartyrFormValues): boolean =>
    values.is_employed === '1';

export const hasFamily = (values: MartyrFormValues): boolean =>
    values.marital_status !== 'single';

/** The public form's required fields, which follow what is typed (employment, «other» rank). */
export function isRequired(
    values: MartyrFormValues,
    field: ScalarField,
): boolean {
    if (EMPLOYMENT.includes(field)) {
        return isEmployed(values);
    }

    return field === 'rank_other'
        ? values.rank === 'other'
        : ALWAYS_REQUIRED.includes(field);
}

export const isMissing = (
    values: MartyrFormValues,
    field: ScalarField,
): boolean => isRequired(values, field) && values[field].trim() === '';

/** How many required boxes are still empty, the family rows included. */
export function missingCount(values: MartyrFormValues): number {
    const fields = [...ALWAYS_REQUIRED, ...EMPLOYMENT, 'rank_other' as const];
    const scalar = fields.filter((field) => isMissing(values, field)).length;

    if (!hasFamily(values)) {
        return scalar;
    }

    const children = values.children.flatMap((child) => Object.values(child));
    const spouses = values.spouses.map((spouse) => spouse.full_name);

    return (
        scalar +
        [...children, ...spouses].filter((value) => value.trim() === '').length
    );
}

export const rowHasData = (row: ChildRow | SpouseRow): boolean =>
    Object.values(row).some((value) => value.trim() !== '');

/** Keeps the typed rows and adds empty ones, or cuts from the end. */
export function resizeChildren(rows: ChildRow[], count: number): ChildRow[] {
    const size = Math.min(Math.max(count, 0), MAX_CHILDREN);

    return Array.from(
        { length: size },
        (_, index) => rows[index] ?? { ...EMPTY_CHILD },
    );
}

export const dropsData = (rows: ChildRow[], count: number): boolean =>
    rows.slice(count).some(rowHasData);

/** Hidden sections are sent empty, so the server never refuses a box nobody can see. */
export function cleanForSubmit<T extends MartyrFormValues>(values: T): T {
    const employment = isEmployed(values)
        ? {}
        : { employer: '', job_title: '', salary: '', salary_currency: '' };
    const family = hasFamily(values) ? {} : { spouses: [], children: [] };
    const rank = values.rank === 'other' ? {} : { rank_other: '' };

    return { ...values, ...employment, ...family, ...rank };
}

export function spouseTitle(gender: string): string {
    if (gender === 'male') {
        return 'الزوجة';
    }

    return gender === 'female' ? 'الزوج' : 'الزوج/ة';
}
