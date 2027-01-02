import fs from 'node:fs';
import path from 'node:path';
import { STATE_DIR } from './accounts';

type SeededPerson = {
    id: number;
    name: string;
    national_id: string;
    phone: string;
};
type SeededCase = { id: number; number: number };
type SeededRequest = { id: number; name: string; national_id?: string };

export type SeedData = {
    governorates: { a: string; b: string };
    committees: { a: string };
    persons: Record<
        | 'hamza'
        | 'abu'
        | 'second'
        | 'edit'
        | 'create'
        | 'duplicate'
        | 'disburse'
        | 'reject'
        | 'revert'
        | 'reject_dup'
        | 'corr_one'
        | 'corr_two'
        | 'corr_three'
        | 'repeat'
        | 'repeat_form'
        | 'list_delete'
        | 'paid_delete'
        | 'paid_edit'
        | 'replace_old'
        | 'replace_new',
        SeededPerson
    >;
    case_studies: Record<
        | 'disburse'
        | 'reject'
        | 'duplicate'
        | 'reject_dup'
        | 'revert'
        | 'corr_one'
        | 'corr_two'
        | 'corr_three'
        | 'repeat'
        | 'repeat_form'
        | 'list_delete'
        | 'paid_delete'
        | 'paid_edit'
        | 'replace',
        SeededCase
    >;
    /** The individual letter of the study `paid_edit`, made by the seeder. */
    paid_edit_letter: { number: string };
    external_cases: Record<
        | 'a'
        | 'b'
        | 'candidate_1'
        | 'candidate_2'
        | 'disburse'
        | 'reject'
        | 'letter_paid'
        | 'removable'
        | 'removable_paid',
        SeededCase
    >;
    external_batch: SeededCase;
    /** The monthly budget data: the first fund and the pending records the monthly specs disburse. */
    budget: {
        fund: string;
        study_fund: SeededCase;
        study_warning: SeededCase;
        external: SeededCase;
    };
    member_requests: Record<
        'a1' | 'a2' | 'a3' | 'b' | 'approved_1' | 'approved_2' | 'paged_last',
        SeededRequest
    >;
    /** A registry member of governorate A with no request, for the add-case spec. */
    addable_case: { name: string; national_id: string };
    /** A spare ticket of governorate A that no member has used. */
    fresh_ticket_code: string;
    /** A letter of governorate B: governorate A's account must get 404 for it. */
    other_letter: { id: number; number: string };
    /** Registry members the import specs of #264 upload a different name for, one per import. */
    import_diff: Record<
        'committee' | 'portal' | 'portal_fix' | 'portal_exclude',
        { name: string; national_id: string }
    >;
    /** Tickets with a history (#230): one used by a member with a request, one revoked after failed attempts. */
    ticket_history: {
        governorate_id: number;
        used_ticket_id: number;
        request_id: number;
        person: { name: string; national_id: string };
    };
    /** Studies for the field-correspondence specs (#280). */
    field_correspondence: Record<
        | 'a1'
        | 'a2'
        | 'b'
        | 'pending'
        | 'pending_ro'
        | 'mix_a'
        | 'mix_b'
        | 'del_a'
        | 'del_b',
        SeededCase
    >;
    /** The people of the sheet-check spec: paid once, never paid, and the paid one of two namesakes. */
    sheet_check: {
        paid: { name: string; number: number };
        unpaid: { name: string };
        twin: { name: string; national_id: string };
    };
    /** The person of the structure-check spec, kept in governorate «a». */
    structure_check: {
        known: { name: string; national_id: string };
    };
    /** The people of the saved-lists spec: one the file names with their ID, one it names without. */
    saved_lists: {
        known: { id: number; name: string; national_id: string };
        near: { id: number; name: string };
    };
    /** What the studies sent by governorate A add to its home page (#281): counts and the paid amounts per currency. */
    governorate_home: {
        disbursed: number;
        rejected: number;
        ils: string;
        usd: string;
    };
};

function load(): SeedData {
    const file = path.join(STATE_DIR, 'data.json');

    return JSON.parse(fs.readFileSync(file, 'utf8')) as SeedData;
}

/**
 * What E2eSeeder created. Ids and phones are read from its gitignored state file, never written in code. The file is
 * read on first use, so the specs can be listed (and parsed) before any seeding happened.
 */
export function seed(): SeedData {
    let cached: SeedData | undefined;

    return new Proxy({} as SeedData, {
        get: (_target, key: keyof SeedData) => (cached ??= load())[key],
    });
}
