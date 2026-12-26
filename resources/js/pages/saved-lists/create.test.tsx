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

const confirmButton = () =>
    screen.getByRole('button', { name: 'حفظ وإضافة 1 إلى الهيكل' });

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

        fireEvent.click(saveButton());
        expect(screen.getByRole('alertdialog').textContent).toContain(
            'سيُضاف إلى الهيكل: 1. سيُربط بسجلات موجودة: 1.',
        );
        fireEvent.click(confirmButton());

        await waitFor(() =>
            expect(inertia.router.visit).toHaveBeenCalledWith('/saved-lists/7'),
        );
        expect(fetchSpy).toHaveBeenCalledTimes(2);
        const form = (fetchSpy.mock.calls[1][1] as { body: FormData }).body;
        expect(form.get('name')).toBe('كشف تجريبي');
        expect(form.get('token')).toBe('b'.repeat(64));
        expect(form.get('file_sha256')).toBe('a'.repeat(64));
    });

    it('shows a taken name under its field and keeps the preview', async () => {
        await checked(
            json(preview()),
            json({ errors: { name: ['يوجد كشف بهذا الاسم'] } }, 422),
        );
        set('#list-name', 'كشف تجريبي');

        fireEvent.click(saveButton());
        fireEvent.click(confirmButton());

        expect(await screen.findByText('يوجد كشف بهذا الاسم')).toBeTruthy();
        expect(
            screen.getByRole('heading', { name: 'نتيجة الفحص' }),
        ).toBeTruthy();
    });

    it('asks for a new check when the result is stale', async () => {
        const message = 'تغيرت النتيجة منذ الفحص. افحص الملف مرة أخرى';
        await checked(
            json(preview()),
            json({ errors: { token: [message] } }, 422),
        );
        set('#list-name', 'كشف تجريبي');

        fireEvent.click(saveButton());
        fireEvent.click(confirmButton());

        expect(await screen.findByText(message)).toBeTruthy();
        expect(
            screen.queryByRole('heading', { name: 'نتيجة الفحص' }),
        ).toBeNull();
    });

    it('does not offer to save a sheet that is saved already', async () => {
        await checked(
            json(preview({ saved_in: { id: 3, name: 'كشف قديم' } })),
        );

        expect(screen.getByText(/محفوظة في كشف «/)).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'حفظ الكشف' })).toBeNull();
    });
});
