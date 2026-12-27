// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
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
            <option value="">—</option>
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
            governorate: null,
            phone: null,
            task: null,
            date: null,
        },
    },
    needs_columns: false,
    summary: {
        rows: 3,
        linked: 1,
        added: 1,
        waiting: 1,
        ignored: 0,
        unread_dates: 0,
        cut: 0,
    },
    samples: {
        linked: [{ row: 2, name: 'اسم موجود تجريبي', person: 'سجل تجريبي' }],
        added: [{ row: 3, name: 'اسم جديد تجريبي', national_id: null }],
        waiting: [{ row: 4, name: 'اسم معلق', reason: 'السطر بلا اسم' }],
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
    render(
        <SavedListCreate
            maxBytes={5 * 1024 * 1024}
            maxRows={5000}
            kinds={[
                {
                    value: 'martyrs',
                    label: 'شهداء',
                    date_label: 'تاريخ الاستشهاد',
                },
                { value: 'general', label: 'عام', date_label: 'التاريخ' },
            ]}
        />,
    );
}

/** Renders, picks the kind and the file, and checks the names. */
async function checked(...answers: Promise<Response>[]) {
    const fetchSpy = vi.fn();
    answers.forEach((answer) => fetchSpy.mockReturnValueOnce(answer));
    vi.stubGlobal('fetch', fetchSpy);
    renderPage();
    set('#list-kind', 'martyrs');
    fireEvent.change(document.querySelector('#sheet-file')!, {
        target: { files: [upload] },
    });
    fireEvent.click(screen.getByRole('button', { name: 'فحص الأسماء' }));
    await screen.findByRole('heading', { name: 'نتيجة الفحص' });

    return fetchSpy;
}

const saveButton = () => screen.getByRole('button', { name: 'حفظ الكشف' });

const confirmButton = () => button('حفظ وإضافة 1 إلى الهيكل');

const columnsBox = () =>
    screen.getByRole('checkbox', { name: 'الأعمدة صحيحة' });

/** Opens the save dialog and ticks the columns, so that it can be confirmed. */
function askToSave() {
    fireEvent.click(saveButton());
    fireEvent.click(columnsBox());
}

const takenLines = () =>
    within(screen.getByRole('alertdialog'))
        .getAllByRole('listitem')
        .map((line) => line.textContent);

describe('SavedListCreate', () => {
    it('asks for the kind and the file before anything is sent', () => {
        const fetchSpy = vi.fn();
        vi.stubGlobal('fetch', fetchSpy);
        renderPage();

        fireEvent.click(screen.getByRole('button', { name: 'فحص الأسماء' }));

        expect(screen.getByText('اختر نوع الكشف.')).toBeTruthy();
        expect(screen.getByText('اختر ملف Excel.')).toBeTruthy();
        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('shows the preview and guards the page from then on', async () => {
        const fetchSpy = await checked(json(preview()));

        const form = (fetchSpy.mock.calls[0][1] as { body: FormData }).body;
        expect(form.get('kind')).toBe('martyrs');
        expect(screen.getByText('موجود في الهيكل')).toBeTruthy();
        expect(screen.getByText('سيضاف إلى الهيكل')).toBeTruthy();
        expect(
            screen.getByText('يمكن تأكيد الأسماء المعلقة بعد الحفظ'),
        ).toBeTruthy();
        expect(unsaved).toHaveBeenLastCalledWith(true);
    });

    it('drops the preview when the kind changes', async () => {
        await checked(json(preview()));

        set('#list-kind', 'general');

        expect(
            screen.queryByRole('heading', { name: 'نتيجة الفحص' }),
        ).toBeNull();
    });

    it('asks for a name before the confirmation', async () => {
        await checked(json(preview()));

        fireEvent.click(saveButton());

        expect(screen.getByText('اكتب اسماً للكشف')).toBeTruthy();
        expect(screen.queryByRole('alertdialog')).toBeNull();
    });

    it('saves once with the token and goes to the list', async () => {
        const fetchSpy = await checked(
            json(preview()),
            json({ redirect: '/saved-lists/7' }),
        );
        set('#list-name', ' كشف تجريبي ');

        askToSave();
        expect(screen.getByRole('alertdialog').textContent).toContain(
            'سيُضاف إلى الهيكل: 1. سيُربط بسجلات موجودة: 1.',
        );
        const confirm = confirmButton();
        fireEvent.click(confirm);
        fireEvent.click(confirm);

        await waitFor(() =>
            expect(inertia.router.visit).toHaveBeenCalledWith('/saved-lists/7'),
        );
        expect(fetchSpy).toHaveBeenCalledTimes(2);
        const form = (fetchSpy.mock.calls[1][1] as { body: FormData }).body;
        expect(form.get('name')).toBe('كشف تجريبي');
        expect(form.get('token')).toBe('b'.repeat(64));
        expect(form.get('file_sha256')).toBe('a'.repeat(64));
    });

    it('keeps the confirmation off until the columns are ticked, on every opening', async () => {
        const fetchSpy = await checked(json(preview()));
        set('#list-name', 'كشف تجريبي');

        fireEvent.click(saveButton());
        expect(confirmButton().disabled).toBe(true);
        fireEvent.click(columnsBox());
        expect(confirmButton().disabled).toBe(false);

        fireEvent.click(button('إلغاء'));
        fireEvent.click(saveButton());

        expect(columnsBox().getAttribute('aria-checked')).toBe('false');
        expect(confirmButton().disabled).toBe(true);
        fireEvent.click(confirmButton());
        expect(fetchSpy).toHaveBeenCalledTimes(1);
    });

    it('names every taken column with its letter, heading and an example', async () => {
        const { columns } = preview();
        const column = (
            index: number,
            letter: string,
            header: string | null,
            samples: string[],
        ) => ({ index, letter, header, samples });
        await checked(
            json(
                preview({
                    columns: {
                        ...columns,
                        list: [
                            column(0, 'A', 'الاسم', ['اسم تجريبي']),
                            column(1, 'B', 'تاريخ الاستشهاد', ['2030-01-01']),
                            column(2, 'C', null, []),
                        ],
                        chosen: { ...columns.chosen, date: 1, task: 2 },
                    },
                }),
            ),
        );
        set('#list-name', 'كشف تجريبي');

        fireEvent.click(saveButton());

        expect(takenLines()).toEqual([
            'الاسم: العمود A (الاسم)، مثال: اسم تجريبي',
            'الهوية: بدون',
            'المهمة: العمود C',
            'تاريخ الاستشهاد: العمود B (تاريخ الاستشهاد)، مثال: 2030-01-01',
        ]);
        expect(screen.getByText('2030-01-01').getAttribute('dir')).toBe('ltr');
    });

    it('shows a taken name under its field and keeps the preview', async () => {
        await checked(
            json(preview()),
            json({ errors: { name: ['يوجد كشف بهذا الاسم'] } }, 422),
        );
        set('#list-name', 'كشف تجريبي');

        askToSave();
        fireEvent.click(confirmButton());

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
        await waitFor(() =>
            expect(saveButton()).toHaveProperty('disabled', false),
        );

        askToSave();
        fireEvent.click(confirmButton());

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
        set('#list-kind', 'martyrs');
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

        askToSave();
        fireEvent.click(confirmButton());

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

        askToSave();
        fireEvent.click(confirmButton());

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

        askToSave();
        fireEvent.click(confirmButton());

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
        askToSave();
        fireEvent.click(confirmButton());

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

    it('warns that a list of martyrs would be saved without its dates', async () => {
        await checked(json(preview()));

        expect(
            screen.getByText(/لم نجد عمود تاريخ الاستشهاد، فسيُحفظ الكشف بلا/),
        ).toBeTruthy();
        expect(screen.getByText(/عمود الجوال: بدون/)).toBeTruthy();
    });

    it('does not warn when the date was found, and names its column', async () => {
        const { columns } = preview();
        await checked(
            json(
                preview({
                    columns: {
                        ...columns,
                        list: [
                            ...columns.list,
                            {
                                index: 1,
                                letter: 'B',
                                header: 'تاريخ الاستشهاد',
                                samples: [],
                            },
                        ],
                        chosen: { ...columns.chosen, date: 1 },
                    },
                }),
            ),
        );

        expect(screen.queryByText(/لم نجد عمود تاريخ/)).toBeNull();
        expect(
            screen.getByText(/عمود تاريخ الاستشهاد: B \(تاريخ الاستشهاد\)/),
        ).toBeTruthy();
    });

    it('does not ask a general list for a date', async () => {
        const fetchSpy = vi.fn().mockReturnValueOnce(json(preview()));
        vi.stubGlobal('fetch', fetchSpy);
        renderPage();
        set('#list-kind', 'general');
        fireEvent.change(fileInput(), { target: { files: [upload] } });

        fireEvent.click(button('فحص الأسماء'));
        await screen.findByRole('heading', { name: 'نتيجة الفحص' });

        expect(screen.queryByText(/لم نجد عمود التاريخ/)).toBeNull();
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
        expect(
            screen.queryByText('يمكن تأكيد الأسماء المعلقة بعد الحفظ'),
        ).toBeNull();
        expect(unsaved).toHaveBeenLastCalledWith(false);
    });
});
