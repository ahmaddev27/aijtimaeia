import type { Currency } from '@/lib/format';
import type { IdStatus } from '@/lib/national-id';
import { lookupPerson as lookupPersonRoute } from '@/routes/case-studies';

export type Option = { value: string; label: string };

export type NamedItem = { id: number; name: string };

export type Lookups = {
    governorates: NamedItem[];
    sectors: (NamedItem & { governorate_id: number })[];
    regions: (NamedItem & { sector_id: number })[];
    orgTasks: NamedItem[];
};

export type PersonFields = {
    national_id: string;
    full_name: string;
    gender: string;
    birth_date: string;
    marital_status: string;
    address: string;
    phone_primary: string;
    governorate_id: number | null;
    sector_id: number | null;
    region_id: number | null;
    org_task_id: number | null;
};

export type AlertRow = {
    id: number;
    number: string;
    date: string | null;
    amount: string | null;
    currency: Currency | null;
    currency_label: string | null;
    status: string;
    status_label: string;
};

export type FoundPerson = { id: number } & {
    [K in keyof PersonFields]: PersonFields[K] | null;
};

export type LookupResult = {
    state: 'found' | 'not_found' | 'deleted';
    message: string | null;
    id_status: { value: IdStatus; label: string } | null;
    person?: FoundPerson;
    task_title?: string | null;
    previous_letters?: AlertRow[];
    pending?: AlertRow[];
};

export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** A lookup the server refused; `status` tells an expired session from a throttle. */
export class LookupError extends Error {
    constructor(readonly status: number) {
        super(String(status));
    }
}

export type LookupFailure = 'aborted' | 'expired' | 'throttled' | 'failed';

export const LOOKUP_MESSAGES: Record<'throttled' | 'failed', string> = {
    throttled: 'طلبات البحث كثيرة. انتظر قليلاً ثم حاول مرة أخرى.',
    failed: 'تعذّر البحث، حاول مرة أخرى.',
};

/** What a failed lookup means for the page: a replaced request is silent, a lost session goes to login. */
export function classifyLookupError(error: unknown): LookupFailure {
    if (error instanceof DOMException && error.name === 'AbortError') {
        return 'aborted';
    }

    const status = error instanceof LookupError ? error.status : 0;

    if (status === 401 || status === 419) {
        return 'expired';
    }

    return status === 429 ? 'throttled' : 'failed';
}

/** POSTs JSON; names and ids travel in the body so they never reach a URL or an access log. */
export async function postLookup<T>(
    url: string,
    body: Record<string, string | number>,
    signal?: AbortSignal,
): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
        signal,
    });

    if (!response.ok) {
        throw new LookupError(response.status);
    }

    return response.json();
}

/** Looks a person up by national id. */
export function lookupPerson(
    nationalId: string,
    signal?: AbortSignal,
): Promise<LookupResult> {
    return postLookup(
        lookupPersonRoute.url(),
        { national_id: nationalId },
        signal,
    );
}

/** The same answer for a name chosen from the list: that person may have no usable national id. */
export function lookupPersonById(
    personId: number,
    signal?: AbortSignal,
): Promise<LookupResult> {
    return postLookup(
        lookupPersonRoute.url(),
        { person_id: personId },
        signal,
    );
}

export const EMPTY_PERSON: PersonFields = {
    national_id: '',
    full_name: '',
    gender: '',
    birth_date: '',
    marital_status: '',
    address: '',
    phone_primary: '',
    governorate_id: null,
    sector_id: null,
    region_id: null,
    org_task_id: null,
};

/** The form values of a found person: a missing value becomes an empty field the user can fill. */
export function personFields(person: FoundPerson): PersonFields {
    return {
        national_id: person.national_id ?? '',
        full_name: person.full_name ?? '',
        gender: person.gender ?? '',
        birth_date: person.birth_date ?? '',
        marital_status: person.marital_status ?? '',
        address: person.address ?? '',
        phone_primary: person.phone_primary ?? '',
        governorate_id: person.governorate_id ?? null,
        sector_id: person.sector_id ?? null,
        region_id: person.region_id ?? null,
        org_task_id: person.org_task_id ?? null,
    };
}

/** The fields that already have a value are locked for the first save button (FR-CS-05). */
export function lockedFields(
    stored: PersonFields | null,
): Set<keyof PersonFields> {
    if (stored === null) {
        return new Set();
    }

    return new Set(
        (Object.keys(stored) as (keyof PersonFields)[]).filter(
            (key) => stored[key] !== '' && stored[key] !== null,
        ),
    );
}
