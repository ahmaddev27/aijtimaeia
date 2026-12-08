import { xsrfToken } from '@/lib/case-study';
import { lookupPerson as lookupRoute } from '@/routes/external-cases';
import type {
    CaseFields,
    FoundPerson,
    GovernorateScope,
    LookupResult,
    PersonData,
} from './types';

export const EMPTY_PERSON: PersonData = {
    full_name: '',
    gender: '',
    birth_date: '',
    marital_status: '',
    phone: '',
    governorate_id: null,
    address: '',
};

export const EMPTY_CASE: CaseFields = {
    family_size: '',
    housing_type: '',
    housing_condition: '',
    rent_amount: '',
    rent_currency: '',
    case_description: '',
    amount: '',
    currency: '',
};

/** A lookup the server refused: the status tells a throttle from a bad id, `errors` carries the id's message. */
export class LookupRefused extends Error {
    constructor(
        readonly status: number,
        readonly detail: string | null,
    ) {
        super(String(status));
    }
}

export const THROTTLED_MESSAGE =
    'طلبات البحث كثيرة. انتظر قليلاً ثم حاول مرة أخرى.';
export const FAILED_MESSAGE = 'تعذّر البحث، حاول مرة أخرى.';

async function refusalDetail(response: Response): Promise<string | null> {
    try {
        const body = await response.json();

        return body?.errors?.national_id?.[0] ?? body?.message ?? null;
    } catch {
        return null;
    }
}

/** Looks the id up; it travels in the body so it never reaches a URL or an access log. */
export async function lookupNationalId(
    nationalId: string,
    signal?: AbortSignal,
): Promise<LookupResult> {
    const response = await fetch(lookupRoute.url(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({ national_id: nationalId }),
        signal,
    });

    if (!response.ok) {
        throw new LookupRefused(
            response.status,
            await refusalDetail(response),
        );
    }

    return response.json();
}

/** The message to show for a failed lookup; null when the request was only replaced by a newer one. */
export function failureMessage(error: unknown): string | null {
    if (error instanceof DOMException && error.name === 'AbortError') {
        return null;
    }

    if (error instanceof LookupRefused) {
        if (error.status === 429) {
            return error.detail ?? THROTTLED_MESSAGE;
        }

        if (error.status === 422 && error.detail) {
            return error.detail;
        }
    }

    return FAILED_MESSAGE;
}

/** The form values of a found person; a scoped user's governorate is always their own. */
export function personData(
    person: FoundPerson,
    scope: GovernorateScope,
): PersonData {
    return {
        full_name: person.full_name ?? '',
        gender: person.gender ?? '',
        birth_date: person.birth_date ?? '',
        marital_status: person.marital_status ?? '',
        phone: person.phone ?? '',
        governorate_id: scope.all
            ? (person.governorate_id ?? null)
            : scope.own_id,
        address: person.address ?? '',
    };
}

export function emptyPerson(scope: GovernorateScope): PersonData {
    return {
        ...EMPTY_PERSON,
        governorate_id: scope.all ? null : scope.own_id,
    };
}
