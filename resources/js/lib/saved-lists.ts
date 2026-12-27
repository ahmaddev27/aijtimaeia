import { xsrfToken } from '@/lib/case-study';
import { PreviewError } from '@/lib/case-study-import';
import { appendSheetSetup, readAnswer } from '@/lib/sheet-check';
import type {
    IgnoredRow,
    SheetColumns,
    SheetInfo,
    SheetSetup,
} from '@/lib/sheet-check';
import { preview as previewRoute, store } from '@/routes/saved-lists';
import { candidates, differences, search } from '@/routes/saved-lists/rows';

export const LIST_ROLES = [
    'name',
    'id',
    'phone',
    'phone_secondary',
    'governorate',
    'sector',
    'region',
    'task',
    'gender',
    'date',
] as const;

export type ListRole = (typeof LIST_ROLES)[number];

const ROLE_NAMES: Record<ListRole, string> = {
    name: 'الاسم',
    id: 'الهوية',
    phone: 'الجوال',
    phone_secondary: 'جوال آخر',
    governorate: 'المحافظة',
    sector: 'القاطع',
    region: 'المنطقة',
    task: 'المهمة',
    gender: 'الجنس',
    date: 'التاريخ',
};

export const COLUMN_LABELS: Record<string, string> = Object.fromEntries(
    Object.entries(ROLE_NAMES).map(([role, name]) => [role, `عمود ${name}`]),
);

/** The values of a row that the file wrote as text, with the longest each may be. */
export const ROW_FIELDS = [
    { key: 'name', label: 'الاسم في الملف', max: 190 },
    { key: 'national_id_text', label: 'رقم الهوية', max: 40 },
    { key: 'phone_text', label: 'الجوال', max: 60 },
    { key: 'phone_secondary_text', label: 'جوال آخر', max: 60 },
    { key: 'governorate_text', label: 'المحافظة', max: 100 },
    { key: 'sector_text', label: 'القاطع', max: 100 },
    { key: 'region_text', label: 'المنطقة', max: 100 },
    { key: 'task_text', label: 'المهمة', max: 150 },
    { key: 'gender_text', label: 'الجنس', max: 20 },
] as const;

export type RowField = (typeof ROW_FIELDS)[number]['key'];

export type RowStatus = 'ok' | 'differs' | 'missing' | 'choose';

export const STATUS_LABELS: Record<RowStatus, string> = {
    ok: 'موجود في الهيكل',
    differs: 'بياناته مختلفة',
    missing: 'غير موجود في الهيكل',
    choose: 'يحتاج اختياراً',
};

export type Ref = { id: number; name: string };

export type Preview = {
    file_sha256: string;
    token: string;
    sheets: SheetInfo[];
    sheet: number;
    other_sheets: string[];
    columns: SheetColumns<ListRole>;
    needs_columns: boolean;
    summary: Record<RowStatus, number> & {
        rows: number;
        ignored: number;
        unread_dates: number;
        cut: number;
    };
    samples: {
        ok: { row: number; name: string | null; person: string }[];
        differs: {
            row: number;
            name: string | null;
            person: string;
            fields: string[];
        }[];
        missing: {
            row: number;
            name: string | null;
            national_id: string | null;
        }[];
        choose: { row: number; name: string | null; reason: string }[];
    };
    ignored: IgnoredRow[];
    unread: { row: number; name: string | null; text: string }[];
    saved_in: Ref | null;
};

export type ListItem = {
    id: number;
    name: string;
    rows: number;
    people: number;
    differs: number;
    missing: number;
    choose: number;
    created_by: string | null;
    created_at: string;
};

export type ListRow = Record<RowField, string | null> & {
    id: number;
    row_number: number;
    event_date: string | null;
    event_date_label: string | null;
    event_date_text: string | null;
    cut: string[];
    status: RowStatus;
    diff: { field: string; label: string }[];
    wait: { value: string; label: string } | null;
    link: { value: string; label: string } | null;
    person: {
        id: number;
        name: string;
        national_id: string | null;
        deleted: boolean;
    } | null;
    aid: { count: number; last_date: string | null; hidden: boolean } | null;
};

export type RowDifference = {
    field: string;
    label: string;
    file: string | null;
    structure: string | null;
    can_apply: boolean;
    why_not: string | null;
};

export type Card = {
    person_id: number;
    name: string;
    national_id: string | null;
    birth_date: string | null;
    phone: string | null;
    governorate: string | null;
    deleted: boolean;
};

export type Candidate = Card & { relation: string | null; holds_id: boolean };

export type Candidates = {
    candidates: Candidate[];
    outside: { name: string | null; relation: string | null }[];
    more: number;
    add: {
        with_id: boolean;
        without_id: boolean;
        holder: string | null;
        blocked: string | null;
    };
};

export type Search = { results: Card[]; hint: string | null };

export type Paginated<T> = {
    data: T[];
    page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type ListUpload = {
    file: File;
    setup: SheetSetup<ListRole>;
    fileSha256?: string;
};

export function buildListForm({
    file,
    setup,
    fileSha256,
}: ListUpload): FormData {
    const data = new FormData();
    data.append('file', file);
    appendSheetSetup(data, setup, LIST_ROLES);

    if (fileSha256 !== undefined) {
        data.append('file_sha256', fileSha256);
    }

    return data;
}

/** The names travel in the body, and the server never lets an answer be cached. */
async function post<T>(url: string, body?: BodyInit, json = false): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(json ? { 'Content-Type': 'application/json' } : {}),
        },
        body,
    });

    return readAnswer<T>(response);
}

export const previewList = (form: FormData) =>
    post<Preview>(previewRoute.url(), form);

export const saveList = (form: FormData) =>
    post<{ redirect: string }>(store.url(), form);

export const fetchCandidates = (list: number, row: number) =>
    post<Candidates>(candidates.url({ list, row }));

export const fetchDifferences = (list: number, row: number) =>
    post<{ fields: RowDifference[] }>(differences.url({ list, row }));

export const searchRegistry = (list: number, row: number, q: string) =>
    post<Search>(search.url({ list, row }), JSON.stringify({ q }), true);

/** What to tell the user when a request made outside Inertia fails. */
export function listErrorMessage(error: unknown): string {
    if (!(error instanceof PreviewError)) {
        return 'تعذّر الاتصال بالخادم. تأكد من الإنترنت ثم حاول مرة أخرى.';
    }

    if ([401, 419, 423].includes(error.status)) {
        return 'انتهت جلستك. سجّل الدخول في تبويب جديد ثم أعد المحاولة.';
    }

    if (error.status === 429) {
        return 'الطلبات كثيرة. انتظر قليلاً ثم حاول';
    }

    if (error.status === 404) {
        return 'هذا السطر لم يعد موجوداً. حدّث الصفحة.';
    }

    return Object.values(error.fields)[0] ?? 'تعذّر إتمام الطلب، حاول مرة أخرى.';
}
