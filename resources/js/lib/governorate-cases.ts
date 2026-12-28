import { xsrfToken } from '@/lib/case-study';
import type { ImportPreview } from '@/lib/case-study-import';
import { firstMessages, PreviewError } from '@/lib/case-study-import';
import { appendCorrections } from '@/lib/import-corrections';
import type { Corrections } from '@/lib/import-corrections';
import { appendExclusions } from '@/lib/import-exclusions';
import type { Exclusions } from '@/lib/import-exclusions';
import { lookup } from '@/routes/governorate/cases';
import { preview as previewRoute } from '@/routes/governorate/cases/import';

/** What the registry holds of the person, shown read-only on the add-case form. */
export type RegistryCasePerson = {
    outside: false;
    full_name: string;
    gender: string | null;
    birth_date: string | null;
    marital_status: string | null;
    address: string | null;
    phone_primary: string | null;
    task_title: string | null;
    /** The registry lacks these, so the form asks for them. */
    missing: ('gender' | 'marital_status')[];
};

/** Nobody in the registry holds the id: the form asks for the person's data. */
export type OutsideCasePerson = {
    outside: true;
    /** The id does not pass the check digit. */
    unchecked_id: boolean;
};

export type CaseLookup = RegistryCasePerson | OutsideCasePerson;

export type CaseImportResult = {
    count: number;
    /** The Excel rows the user left out of this import. */
    excluded?: number[];
};

const JSON_HEADERS = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
};

async function refusal(response: Response): Promise<PreviewError> {
    const fields =
        response.status === 422 ? firstMessages(await response.json()) : {};

    return new PreviewError(response.status, fields);
}

/** The id travels in the body so it never reaches a URL or an access log. */
export async function lookupCase(nationalId: string): Promise<CaseLookup> {
    const response = await fetch(lookup.url(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            ...JSON_HEADERS,
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({ national_id: nationalId }),
    });

    if (!response.ok) {
        throw await refusal(response);
    }

    return response.json();
}

/** Sends the file to be checked. Nothing is stored by the server, and the answer is never cached. */
export async function previewCaseImport(
    file: File,
    corrections: Corrections = {},
    excluded: Exclusions = [],
): Promise<ImportPreview> {
    const body = new FormData();
    body.append('file', file);
    appendCorrections(body, corrections);
    appendExclusions(body, excluded);

    const response = await fetch(previewRoute.url(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { ...JSON_HEADERS, 'X-XSRF-TOKEN': xsrfToken() },
        body,
    });

    if (!response.ok) {
        throw await refusal(response);
    }

    return response.json();
}
