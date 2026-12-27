// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { Preview } from '@/lib/saved-lists';
import { inertia, resetInertia } from '@/test/inertia';
import SavedListCreate from './create';

const unsaved = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/hooks/use-unsaved-changes', () => ({
    useUnsavedChanges: unsaved,
    leaveWithoutWarning: (run: () => void) => run(),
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
vi.mock('@/routes/saved-lists', () => ({
    index: () => '/saved-lists',
    create: () => '/saved-lists/create',
    show: { url: (id: number) => `/saved-lists/${id}` },
    preview: { url: () => '/saved-lists/preview' },
    store: { url: () => '/saved-lists' },
}));
vi.mock('@/routes/saved-lists/rows', () => ({
    candidates: {},
    differences: {},
    search: {},
}));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

beforeEach(() => {
    resetInertia();
    unsaved.mockClear();
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const preview = (over: Partial<Preview> = {}): Preview => ({
    file_sha256: 'a'.repeat(64),
    token: 'b'.repeat(64),
    sheets: [{ index: 0, name: 'ورقة', visible: true }],
    sheet: 0,
    other_sheets: [],
    columns: {
        header_row: 1,
        list: [{ index: 0, letter: 'A', header: 'الاسم', samples: [] }],
        chosen: {
            name: 0,
            id: null,
            phone: null,
            phone_secondary: null,
            governorate: null,
            sector: null,
            region: null,
            task: null,
            gender: null,
            date: null,
        },
    },
    needs_columns: false,
    summary: {
        rows: 4,
        ok: 1,
        differs: 1,
        missing: 1,
        choose: 1,
        ignored: 0,
        unread_dates: 0,
        cut: 0,
    },
    samples: {
        ok: [{ row: 2, name: 'اسم موجود تجريبي', person: 'سجل تجريبي' }],
        differs: [
            {
                row: 3,
                name: 'اسم مختلف تجريبي',
                person: 'سجل آخر تجريبي',
                fields: ['الجوال'],
            },
        ],
        missing: [{ row: 4, name: 'اسم جديد تجريبي', national_id: null }],
        choose: [{ row: 5, name: 'اسم معلق', reason: 'السطر بلا اسم' }],
    },
    ignored: [],
    unread: [],
    saved_in: null,
    ...over,
});

const json = (body: unknown, status = 200) =>
    Promise.resolve(new Response(JSON.stringify(body), { status }));

const upload = new File(['x'], 'list.xlsx');

const set = (selector: string, value: string) =>
    fireEvent.change(document.querySelector(selector)!, {
        target: { value },
    });

const fileInput = () => document.querySelector('#sheet-file')!;

const actionBar = () => document.querySelector('[data-sticky-actions]')!;

const button = (name: string) =>
    screen.getByRole<HTMLButtonElement>('button', { name });

const bodyOf = (fetchSpy: ReturnType<typeof vi.fn>, call: number) =>
    (fetchSpy.mock.calls[call][1] as { body: FormData }).body;

/** A sheet with two columns, so that another one can be picked. */
const twoColumns = () =>
    preview({
        columns: {
            ...preview().columns,
            list: [
                { index: 0, letter: 'A', header: 'الاسم', samples: [] },
                { index: 1, letter: 'B', header: 'الاسم الكامل', samples: [] },
            ],
        },
    });

function renderPage() {
    render(<SavedListCreate maxBytes={5 * 1024 * 1024} maxRows={5000} />);
}

/** Renders, picks the file, and checks the names. */
async function checked(...answers: Promise<Response>[]) {
    const fetchSpy = vi.fn();
    answers.forEach((answer) => fetchSpy.mockReturnValueOnce(answer));
    vi.stubGlobal('fetch', fetchSpy);
    renderPage();
    fireEvent.change(fileInput(), { target: { files: [upload] } });
    fireEvent.click(button('فحص الأسماء'));
    await screen.findByRole('heading', { name: 'نتيجة الفحص' });

    return fetchSpy;
}

const save = () => fireEvent.click(button('حفظ الكشف'));

describe('SavedListCreate', () => {
    it('asks for the file before anything is sent', () => {
        const fetchSpy = vi.fn();
        vi.stubGlobal('fetch', fetchSpy);
        renderPage();

        fireEvent.click(button('فحص الأسماء'));

        expect(screen.getByText('اختر ملف Excel.')).toBeTruthy();
        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('shows the four results and guards the page from then on', async () => {
        await checked(json(preview()));

        for (const label of [
            'موجود في الهيكل',
            'بياناته مختلفة',
            'غير موجود في الهيكل',
            'يحتاج اختياراً',
        ]) {
            expect(screen.getByText(label)).toBeTruthy();
        }

        expect(screen.getByText(/يختلف: الجوال/)).toBeTruthy();
        expect(screen.getByText(/الحفظ لا يغير شيئاً في الهيكل/)).toBeTruthy();
        expect(unsaved).toHaveBeenLastCalledWith(true);
    });

    it('asks for a name before anything is saved', async () => {
        const fetchSpy = await checked(json(preview()));

        save();

        expect(screen.getByText('اكتب اسماً للكشف')).toBeTruthy();
        expect(fetchSpy).toHaveBeenCalledTimes(1);
    });

    it('saves once with the token and goes to the list', async () => {
        const fetchSpy = await checked(
            json(preview()),
            json({ redirect: '/saved-lists/7' }),
        );
        set('#list-name', ' كشف تجريبي ');

        const confirm = button('حفظ الكشف');
        fireEvent.click(confirm);
        fireEvent.click(confirm);

        await waitFor(() =>
            expect(inertia.router.visit).toHaveBeenCalledWith('/saved-lists/7'),
        );
        expect(fetchSpy).toHaveBeenCalledTimes(2);
        const form = bodyOf(fetchSpy, 1);
        expect(form.get('name')).toBe('كشف تجريبي');
        expect(form.get('token')).toBe('b'.repeat(64));
        expect(form.get('file_sha256')).toBe('a'.repeat(64));
        expect(form.has('kind')).toBe(false);
    });

    it('shows a taken name under its field and keeps the preview', async () => {
        await checked(
            json(preview()),
            json({ errors: { name: ['يوجد كشف بهذا الاسم'] } }, 422),
        );
        set('#list-name', 'كشف تجريبي');

        save();

        expect(await screen.findByText('يوجد كشف بهذا الاسم')).toBeTruthy();
        expect(
            screen.getByRole('heading', { name: 'نتيجة الفحص' }),
        ).toBeTruthy();
    });

    it('asks for a new check when the result is stale and keeps the columns set by hand', async () => {
        const message = 'تغيرت النتيجة منذ الفحص. افحص الملف مرة أخرى';
        const fetchSpy = await checked(
            json(twoColumns()),
            json(twoColumns()),
            json({ errors: { token: [message] } }, 422),
            json(twoColumns()),
        );
        set('#list-name', 'كشف تجريبي');
        fireEvent.click(button('تعديل'));
        set('#sheet-column-name', '1');
        fireEvent.click(button('افحص حسب اختياري'));
        await waitFor(() => expect(button('حفظ الكشف').disabled).toBe(false));

        save();

        expect(await screen.findByText(message)).toBeTruthy();
        expect(
            screen.queryByRole('heading', { name: 'نتيجة الفحص' }),
        ).toBeNull();

        fireEvent.click(button('فحص الأسماء'));
        await screen.findByRole('heading', { name: 'نتيجة الفحص' });
        expect(bodyOf(fetchSpy, 3).get('name_column')).toBe('1');
    });

    it('holds both buttons while a picked column is not applied', async () => {
        const warning = /غيّرت الورقة أو الأعمدة/;
        await checked(json(twoColumns()));
        fireEvent.click(button('تعديل'));

        set('#sheet-column-name', '1');

        expect(screen.getByText(warning).getAttribute('role')).toBe('status');
        expect(button('فحص الأسماء').disabled).toBe(true);
        expect(button('حفظ الكشف').disabled).toBe(true);

        set('#sheet-column-name', '0');

        expect(screen.queryByText(warning)).toBeNull();
        expect(button('فحص الأسماء').disabled).toBe(false);
        expect(button('حفظ الكشف').disabled).toBe(false);
    });

    it('drops the hint while the picked columns are being checked', async () => {
        await checked(
            json(twoColumns()),
            new Promise<Response>(() => undefined),
        );
        fireEvent.click(button('تعديل'));
        set('#sheet-column-name', '1');

        fireEvent.click(button('افحص حسب اختياري'));

        expect(screen.getByText(/يجري فحص الأسماء/)).toBeTruthy();
        expect(screen.queryByText(/غيّرت الورقة أو الأعمدة/)).toBeNull();
        expect(button('حفظ الكشف').disabled).toBe(true);
    });

    it('frees the buttons when the panel is closed with a picked column', async () => {
        await checked(json(twoColumns()));
        fireEvent.click(button('تعديل'));
        set('#sheet-column-name', '1');

        fireEvent.click(button('تعديل'));

        expect(button('حفظ الكشف').disabled).toBe(false);
    });

    it('says that the file may have changed when a check gets no answer', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockRejectedValue(new TypeError('Failed to fetch')),
        );
        renderPage();
        const input = fileInput();
        fireEvent.change(input, { target: { files: [upload] } });

        fireEvent.click(button('فحص الأسماء'));

        expect(
            await screen.findByText(/قراءة الملف. اختر الملف من جديد/),
        ).toBeTruthy();
        expect(fileInput()).not.toBe(input);
    });

    it('empties the file and says where to look when a save gets no answer', async () => {
        const fetchSpy = await checked(json(preview()));
        fetchSpy.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        set('#list-name', 'كشف تجريبي');
        const input = fileInput();

        save();

        expect(
            await screen.findByText(/لم يُحفظ، وبعدها اختر الملف من جديد/),
        ).toBeTruthy();
        expect(fileInput()).not.toBe(input);
    });

    it('shows a refused save inside the action bar', async () => {
        const message = 'يجري حفظ آخر الآن. حاول بعد قليل';
        await checked(
            json(preview()),
            json({ errors: { save: [message] } }, 422),
        );
        set('#list-name', 'كشف تجريبي');
        const input = fileInput();

        save();

        await screen.findByText(message);
        expect(actionBar().textContent).toContain(message);
        expect(fileInput()).toBe(input);
    });

    it('shows a refusal of the file under its field', async () => {
        const message = 'تغير الملف منذ الفحص. أعد اختياره';
        await checked(
            json(preview()),
            json({ errors: { file: [message] } }, 422),
        );
        set('#list-name', 'كشف تجريبي');

        save();

        await screen.findByText(message);
        expect(actionBar().textContent).not.toContain(message);
    });

    it('stays where the user went when the save ends after he left', async () => {
        const fetchSpy = await checked(json(preview()));
        let answer: (response: Response) => void = () => {};
        fetchSpy.mockReturnValueOnce(
            new Promise<Response>((resolve) => {
                answer = resolve;
            }),
        );
        set('#list-name', 'كشف تجريبي');
        save();

        cleanup();
        answer(new Response(JSON.stringify({ redirect: '/saved-lists/7' })));
        await new Promise((resolve) => setTimeout(resolve, 20));

        expect(inertia.router.visit).not.toHaveBeenCalled();
    });

    it('shows dates and numbers that could not be read in their own order', async () => {
        await checked(
            json(
                preview({
                    summary: {
                        ...preview().summary,
                        unread_dates: 1,
                        ignored: 1,
                    },
                    unread: [
                        { row: 2, name: 'اسم تجريبي', text: '2030-01-01' },
                    ],
                    ignored: [{ row: 9, text: '5 - 2031-01-01' }],
                }),
            ),
        );

        for (const text of ['2030-01-01', '5 - 2031-01-01']) {
            expect(screen.getByText(text).getAttribute('dir')).toBe('ltr');
        }
    });

    it('leaves words that stand for a date or a row as they are', async () => {
        await checked(
            json(
                preview({
                    summary: {
                        ...preview().summary,
                        unread_dates: 1,
                        ignored: 1,
                    },
                    unread: [
                        { row: 2, name: 'اسم تجريبي', text: 'صيف 2024' },
                    ],
                    ignored: [{ row: 9, text: 'المجموع 12' }],
                }),
            ),
        );

        for (const text of [/صيف 2024/, /المجموع 12/]) {
            expect(screen.getByText(text).closest('[dir="ltr"]')).toBeNull();
        }
    });

    it('warns that a second column of names was not read, by its letter', async () => {
        const { columns } = twoColumns();
        await checked(
            json(
                preview({
                    columns: {
                        ...columns,
                        list: [
                            columns.list[0],
                            { ...columns.list[1], header: ' الاسم ' },
                        ],
                    },
                }),
            ),
        );

        expect(
            screen.getByText(/العمود B عنوانه مثل عنوان عمود الاسم ولم يُقرأ/),
        ).toBeTruthy();
    });

    it('does not warn about a column with another heading', async () => {
        await checked(json(twoColumns()));

        expect(screen.queryByText(/عنوانه مثل عنوان عمود الاسم/)).toBeNull();
    });

    it('does not offer to save a sheet that is saved already', async () => {
        await checked(
            json(preview({ saved_in: { id: 3, name: 'كشف قديم' } })),
        );

        expect(screen.getByText(/محفوظة في كشف «/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'حفظ الكشف' })).toBeNull();
        expect(screen.queryByText(/لم يُحفظ شيء بعد/)).toBeNull();
        expect(screen.queryByText(/الحفظ لا يغير شيئاً/)).toBeNull();
        expect(unsaved).toHaveBeenLastCalledWith(false);
    });
});
