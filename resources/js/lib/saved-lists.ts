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
import { candidates, search } from '@/routes/saved-lists/rows';

export const LIST_ROLES = [
    'name',
    'id',
    'governorate',
    'phone',
    'task',
    'date',
] as const;

export type ListRole = (typeof LIST_ROLES)[number];

export const roleNames = (dateLabel: string): Record<ListRole, string> => ({
    name: 'الاسم',
    id: 'الهوية',
    governorate: 'المحافظة',
    phone: 'الجوال',
    task: 'المهمة',
    date: dateLabel,
});

export const columnLabels = (dateLabel: string): Record<string, string> =>
    Object.fromEntries(
        Object.entries(roleNames(dateLabel)).map(([role, name]) => [
            role,
            `عمود ${name}`,
        ]),
    );

export type ListKind = 'martyrs' | 'general';

export type KindOption = {
    value: ListKind;
    label: string;
    date_label: string;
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
    summary: {
        rows: number;
        linked: number;
        added: number;
        waiting: number;
        ignored: number;
        unread_dates: number;
        cut: number;
    };
    samples: {
        linked: { row: number; name: string | null; person: string }[];
        added: { row: number; name: string; national_id: string | null }[];
        waiting: { row: number; name: string | null; reason: string }[];
    };
    ignored: IgnoredRow[];
    unread: { row: number; name: string | null; text: string }[];
    saved_in: Ref | null;
};

export type ListItem = {
    id: number;
    name: string;
    kind: { value: ListKind; label: string };
    rows: number;
    people: number;
    waiting: number;
    created_by: string | null;
    created_at: string;
};

export type ListRow = {
    id: number;
    row_number: number;
    name: string | null;
    national_id_text: string | null;
    phone_text: string | null;
    event_date: string | null;
    event_date_label: string | null;
    event_date_text: string | null;
    task_text: string | null;
    governorate_text: string | null;
    cut: string[];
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
    kind: ListKind;
    setup: SheetSetup<ListRole>;
    fileSha256?: string;
};

export function buildListForm({
    file,
    kind,
    setup,
    fileSha256,
}: ListUpload): FormData {
    const data = new FormData();
    data.append('file', file);
    data.append('kind', kind);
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
