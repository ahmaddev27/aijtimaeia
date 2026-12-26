// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { SheetCheckResponse, SheetCheckRow } from '@/lib/sheet-check';
import SheetCheckPage from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/hooks/use-unsaved-changes', () => ({
    useUnsavedChanges: () => {},
}));
vi.mock('@/components/option-select', () => ({
    OptionSelect: (props: {
        id: string;
        value: string;
        disabled?: boolean;
        options: { value: string; label: string }[];
        onValueChange: (value: string) => void;
    }) => (
        <select
            id={props.id}
            value={props.value}
            disabled={props.disabled}
            onChange={(event) => props.onValueChange(event.target.value)}
        >
            {props.options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    ),
}));
vi.mock('@/routes/sheet-check', () => ({
    index: () => '/sheet-check',
    check: { url: () => '/sheet-check/check' },
    exportMethod: { url: () => '/sheet-check/export' },
}));
vi.mock('@/routes/case-studies', () => ({
    index: () => '/case-studies',
    show: { url: (id: number) => `/case-studies/${id}` },
    lookupPerson: {},
}));
vi.mock('@/routes/external-cases', () => ({
    show: { url: (id: number) => `/external-cases/${id}` },
}));
vi.mock('@/routes/persons', () => ({
    show: { url: (id: number) => `/persons/${id}` },
}));

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const sheetRow = (
    number: number,
    over: Partial<SheetCheckRow> = {},
): SheetCheckRow => ({
    row: number,
    serial: null,
    file_name: `اسم تجريبي ${number}`,
    file_id: null,
    file_amount: null,
    file_currency: null,
    file_date: null,
    status: 'not_found',
    status_label: 'غير موجود',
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

const reviewRow = sheetRow(2, {
    status: 'review',
    status_label: 'يحتاج تأكيد',
    choice_token: '0123456789abcdef',
    candidates: [
        {
            ref: 'p:7',
            name: 'مرشح تجريبي',
            national_id: null,
            governorate: null,
            relation: 'exact',
            relation_label: 'الاسم نفسه',
            received: true,
            count: 2,
            last_date: '01-02-2026',
        },
    ],
});

const answer = (rows: SheetCheckRow[]): SheetCheckResponse => ({
    file_sha256: 'a'.repeat(64),
    sheets: [{ index: 0, name: 'ورقة', visible: true }],
    sheet: 0,
    other_sheets: [],
    columns: {
        header_row: 1,
        list: [
            { index: 0, letter: 'A', header: 'الاسم', samples: [] },
            { index: 1, letter: 'B', header: 'ملاحظة', samples: [] },
        ],
        chosen: {
            name: 0,
            id: null,
            governorate: null,
            amount: null,
            currency: null,
            date: null,
        },
    },
    needs_columns: false,
    summary: {
        rows: rows.length,
        people: rows.length,
        received: 0,
        not_received: 0,
        review: rows.filter((item) => item.status === 'review').length,
        not_found: rows.filter((item) => item.status === 'not_found').length,
        duplicates: 0,
        amount_differs: 0,
        date_differs: 0,
        ignored: 0,
    },
    ignored: [],
    rows,
});

const upload = new File(['x'], 'list.xlsx');

const fileInput = () =>
    document.querySelector<HTMLInputElement>('#sheet-file')!;

/** Renders the page, picks the file and runs the first check. */
async function checked(rows: SheetCheckRow[], canExport = true) {
    const fetchSpy = vi.fn().mockImplementation(() =>
        Promise.resolve(new Response(JSON.stringify(answer(rows)))),
    );
    vi.stubGlobal('fetch', fetchSpy);

    render(
        <SheetCheckPage
            canExport={canExport}
            maxBytes={5 * 1024 * 1024}
            maxRows={5000}
        />,
    );
    fireEvent.change(fileInput(), { target: { files: [upload] } });
    fireEvent.click(screen.getByRole('button', { name: 'فحص الكشف' }));
    await screen.findByRole('heading', { name: 'نتيجة الفحص' });

    return fetchSpy;
}

const sentForm = (fetchSpy: ReturnType<typeof vi.fn>, call: number) =>
    (fetchSpy.mock.calls[call][1] as { body: FormData }).body;

const tableRows = () => document.querySelectorAll('tbody tr');

describe('SheetCheckPage', () => {
    it('asks for a file before anything is sent', () => {
        const fetchSpy = vi.fn();
        vi.stubGlobal('fetch', fetchSpy);
        render(<SheetCheckPage canExport maxBytes={10} maxRows={5000} />);

        fireEvent.click(screen.getByRole('button', { name: 'فحص الكشف' }));

        expect(screen.getByText('اختر ملف Excel.')).toBeTruthy();
        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('sends the same file again with a corrected column', async () => {
        const fetchSpy = await checked([sheetRow(2)]);

        fireEvent.click(screen.getByRole('button', { name: 'تعديل' }));
        fireEvent.change(document.querySelector('#sheet-column-id')!, {
            target: { value: '1' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'افحص حسب اختياري' }),
        );
        await waitFor(() => expect(fetchSpy).toHaveBeenCalledTimes(2));

        const form = sentForm(fetchSpy, 1);
        expect(form.get('file')).toBe(upload);
        expect(form.get('id_column')).toBe('1');
        expect(form.has('name_column')).toBe(false);
        expect(form.get('file_sha256')).toBe('a'.repeat(64));
    });

    it('offers to refresh once a person is chosen', async () => {
        const fetchSpy = await checked([reviewRow]);
        const download = () =>
            screen.getByRole<HTMLButtonElement>('button', {
                name: 'تنزيل Excel',
            });

        fireEvent.click(
            screen.getAllByRole('button', { name: /اختر الشخص/ })[0],
        );
        fireEvent.click(
            screen.getAllByRole('radio', { name: /مرشح تجريبي/ })[0],
        );

        expect(download().disabled).toBe(true);
        fireEvent.click(
            screen.getByRole('button', { name: 'تحديث النتيجة (1)' }),
        );
        await waitFor(() => expect(fetchSpy).toHaveBeenCalledTimes(2));
        expect(sentForm(fetchSpy, 1).get('choices')).toBe(
            '{"2":{"ref":"p:7","token":"0123456789abcdef"}}',
        );
    });

    it('warns about the third worksheet before the download', async () => {
        await checked([reviewRow]);

        expect(screen.getByText(/ورقة ثالثة اسمها «يحتاج تأكيد»/)).toBeTruthy();
        expect(
            screen.getByRole('button', { name: 'تنزيل Excel' }),
        ).toBeTruthy();
    });

    it('hides the download without the export permission', async () => {
        await checked([sheetRow(2)], false);

        expect(
            screen.queryByRole('button', { name: 'تنزيل Excel' }),
        ).toBeNull();
    });

    it('draws one page of a long sheet', async () => {
        await checked(
            Array.from({ length: 3000 }, (_, index) => sheetRow(index + 2)),
        );

        expect(tableRows()).toHaveLength(50);
        fireEvent.click(screen.getByRole('button', { name: 'التالي' }));
        expect(tableRows()[0].textContent).toContain('اسم تجريبي 52');
    });
});
