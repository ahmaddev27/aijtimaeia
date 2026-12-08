import type { IdStatus } from '@/lib/national-id';

export type Option = { value: string; label: string };
export type NamedItem = { id: number; name: string };

export type StatusValue = { value: string; label: string };

/** One earlier external case of the same person, as the lookup and the show page list it. */
export type PreviousCase = {
    id: number;
    number: string;
    date: string | null;
    status: string;
    status_label: string;
    amount: string | null;
    currency: string | null;
    currency_label: string | null;
    is_open: boolean;
};

export type FoundPerson = {
    national_id: string;
    full_name: string | null;
    gender: string | null;
    birth_date: string | null;
    marital_status: string | null;
    phone: string | null;
    governorate_id: number | null;
    address: string | null;
};

type IdState = { value: IdStatus; label: string };

export type LookupResult =
    | { state: 'structure'; message: string }
    | { state: 'other_governorate'; message: string }
    | {
          state: 'found';
          message: string | null;
          id_status: IdState;
          person: FoundPerson;
          previous_cases: PreviousCase[];
      }
    | { state: 'new'; message: string | null; id_status: IdState };

export type PersonData = {
    full_name: string;
    gender: string;
    birth_date: string;
    marital_status: string;
    phone: string;
    governorate_id: number | null;
    address: string;
};

export type CaseFields = {
    family_size: string;
    housing_type: string;
    housing_condition: string;
    rent_amount: string;
    rent_currency: string;
    case_description: string;
    amount: string;
    currency: string;
};

export type CaseFormData = CaseFields & {
    national_id: string;
    person: PersonData;
};

export type GovernorateScope = { all: boolean; own_id: number | null };

export type CaseOptions = {
    genders: Option[];
    marital_statuses: Option[];
    housing_types: Option[];
    currencies: Option[];
};
