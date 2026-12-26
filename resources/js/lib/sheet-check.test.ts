import { afterEach, describe, expect, it, vi } from 'vitest';
import { PreviewError } from '@/lib/case-study-import';
import {
    buildSheetForm,
    checkSheet,
    fileProblem,
    filterRows,
    indexRows,
    pendingChoices,
    sheetErrorMessage,
    staleRows,
    tabCount,
    withoutRows,
} from '@/lib/sheet-check';
import type { SheetCheckRow, SheetSummary } from '@/lib/sheet-check';

vi.mock('@/routes/sheet-check', () => ({
    check: { url: () => '/sheet-check/check' },
}));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

const MAX = 5 * 1024 * 1024;

const file = () => new File(['x'], 'list.xlsx');

const row = (over: Partial<SheetCheckRow>): SheetCheckRow => ({
    row: 2,
    serial: null,
    file_name: null,
    file_id: null,
    file_amount: null,
    file_currency: null,
    file_date: null,
    status: 'received',
    status_label: 'استلم',
    reason: null,
    reason_label: null,
    person: null,
    matched_by: null,
    notes: [],
    receipts: [],
    candidates: [],
    more_candidates: 0,
    choice: null,
    choice_token: null,
    duplicate_of: null,
    duplicate_rows: [],
    ...over,
});

const respond = (status: number, body: unknown, redirected = false) => {
    const response = new Response(JSON.stringify(body), { status });

    Object.defineProperty(response, 'redirected', { value: redirected });
    const fetchSpy = vi.fn().mockResolvedValue(response);
    vi.stubGlobal('fetch', fetchSpy);
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=abc' });

    return fetchSpy;
};

const refusal = async (): Promise<unknown> =>
    checkSheet(new FormData()).catch((error: unknown) => error);

afterEach(() => vi.unstubAllGlobals());

describe('buildSheetForm', () => {
    it('sends the file alone before anything was set', () => {
        const data = buildSheetForm({
            file: file(),
            setup: { columns: {} },
            choices: {},
        });

        expect([...data.keys()]).toEqual(['file']);
    });

    it('sends the worksheet, the set columns, the choices and the hash', () => {
        const data = buildSheetForm({
            file: file(),
            setup: { sheet: 1, columns: { name: 2, id: -1 } },
            choices: { 4: { ref: 'p:7', token: 'aa' } },
            fileSha256: 'hash',
        });

        expect(data.get('sheet')).toBe('1');
        expect(data.get('name_column')).toBe('2');
        expect(data.get('id_column')).toBe('-1');
        expect(data.has('date_column')).toBe(false);
        expect(data.get('choices')).toBe('{"4":{"ref":"p:7","token":"aa"}}');
        expect(data.get('file_sha256')).toBe('hash');
    });
});

describe('checkSheet', () => {
    it('posts the form with the token and returns the answer', async () => {
        const fetchSpy = respond(200, { rows: [] });
        const form = new FormData();

        await expect(checkSheet(form)).resolves.toEqual({ rows: [] });
        expect(fetchSpy).toHaveBeenCalledWith(
            '/sheet-check/check',
            expect.objectContaining({
                method: 'POST',
                body: form,
                headers: expect.objectContaining({ 'X-XSRF-TOKEN': 'abc' }),
            }),
        );
    });

    it('reads a redirect as a lost session', async () => {
        respond(200, {}, true);

        expect(await refusal()).toMatchObject({ status: 401 });
    });

    it('keeps the field messages of a refused file', async () => {
        respond(422, { errors: { file: ['الملف فارغ.'] } });

        expect(await refusal()).toMatchObject({
            status: 422,
            fields: { file: 'الملف فارغ.' },
        });
    });

    it.each([413, 429, 500])('keeps the status %i', async (status) => {
        respond(status, {});

        expect(await refusal()).toMatchObject({ status });
    });
});

describe('the messages', () => {
    it('names the lost session, the size, the throttle and the network', () => {
        const of = (status: number) =>
            sheetErrorMessage(new PreviewError(status, {}), MAX);

        expect(of(401)).toContain('انتهت جلستك');
        expect(of(413)).toBe('الملف أكبر من 5 ميغابايت.');
        expect(of(429)).toContain('محاولات كثيرة');
        expect(of(500)).toContain('تعذّر فحص الملف');
        expect(sheetErrorMessage(new TypeError('x'), MAX)).toContain(
            'اختر الملف من جديد',
        );
    });

    it('checks the chosen file before it is sent', () => {
        expect(fileProblem(null, MAX)).toBe('اختر ملف Excel.');
        expect(fileProblem(new File(['x'], 'a.csv'), MAX)).toContain('xlsx');
        expect(fileProblem(file(), 0)).toContain('أكبر من');
        expect(fileProblem(file(), MAX)).toBeNull();
    });
});

describe('filterRows', () => {
    const indexed = indexRows([
        row({ row: 2, file_name: 'أحمد تجريبي', file_id: '123456782' }), // @fake-pii
        row({
            row: 3,
            status: 'review',
            file_name: 'سلمى مثال',
            candidates: [
                {
                    ref: 'p:1',
                    name: 'سلمى فلان مثال',
                    national_id: '000000018', // @fake-pii
                    governorate: null,
                    relation: 'contained',
                    relation_label: 'اسم أقصر أو أطول',
                    received: false,
                    count: 0,
                    last_date: null,
                },
            ],
        }),
        row({ row: 4, file_name: 'أحمد تجريبي', duplicate_of: 2 }),
    ]);
    const rowsOf = (...args: Parameters<typeof filterRows>) =>
        filterRows(...args).map((item) => item.row);

    it('counts a repeated person under the duplicates only', () => {
        expect(rowsOf(indexed, 'all', '')).toEqual([2, 3, 4]);
        expect(rowsOf(indexed, 'received', '')).toEqual([2]);
        expect(rowsOf(indexed, 'duplicates', '')).toEqual([4]);
    });

    it('finds Arabic names however the letters are written', () => {
        expect(rowsOf(indexed, 'all', 'احمد')).toEqual([2, 4]);
        expect(rowsOf(indexed, 'all', 'فلان')).toEqual([3]);
    });

    it('looks for digits in the IDs, Arabic-Indic ones too', () => {
        expect(rowsOf(indexed, 'all', '١٢٣٤')).toEqual([2]);
        expect(rowsOf(indexed, 'review', '00000001')).toEqual([3]);
    });
});

describe('choices', () => {
    const one = { ref: 'p:1', token: 't' };

    it('counts the rows the result does not reflect yet', () => {
        expect(pendingChoices({}, {})).toBe(0);
        expect(pendingChoices({ 2: one }, {})).toBe(1);
        expect(pendingChoices({}, { 2: one })).toBe(1);
        expect(pendingChoices({ 2: one }, { 2: one })).toBe(0);
    });

    it('drops the rows the server called stale', () => {
        const stale = staleRows([
            row({
                row: 2,
                notes: [{ key: 'choice_stale', label: '', detail: null }],
            }),
            row({ row: 3 }),
        ]);

        expect(stale).toEqual([2]);
        expect(withoutRows({ 2: one, 3: one }, stale)).toEqual({ 3: one });
    });

    it('takes the tab counts from the summary', () => {
        const summary = { rows: 9, review: 2 } as SheetSummary;

        expect(tabCount(summary, 'all')).toBe(9);
        expect(tabCount(summary, 'review')).toBe(2);
    });
});
