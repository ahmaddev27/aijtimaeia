// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import '@/test/dom';
import type { ListRow } from '@/lib/saved-lists';
import { inertia, resetInertia, setPageProps } from '@/test/inertia';
import SavedListShow from './show';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/routes/saved-lists', () => ({
    index: () => '/saved-lists',
    show: Object.assign((id: number) => `/saved-lists/${id}`, {
        url: (id: number) => `/saved-lists/${id}`,
    }),
    destroy: { url: (id: number) => `/saved-lists/${id}` },
    exportMethod: { url: (id: number) => `/saved-lists/${id}/export` },
    update: { url: (id: number) => `/saved-lists/${id}` },
    addMissing: { url: (id: number) => `/saved-lists/${id}/missing` },
    settleAll: { url: (id: number) => `/saved-lists/${id}/differences` },
    preview: {},
    store: {},
}));
vi.mock('@/routes/saved-lists/rows', () => {
    const url = (args: { list: number; row: number }) =>
        `/saved-lists/${args.list}/rows/${args.row}`;

    return {
        candidates: { url },
        differences: { url },
        search: { url },
        link: { url },
        add: { url },
        unlink: { url: (args: { row: number }) => `/unlink/${args.row}` },
        update: { url },
        destroy: { url: (args: { row: number }) => `/remove/${args.row}` },
    };
});
vi.mock('@/routes/saved-lists/rows/differences', () => ({
    settle: { url: () => '/settle' },
}));
vi.mock('@/routes/persons', () => ({
    show: { url: (id: number) => `/persons/${id}` },
}));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

beforeEach(() => {
    resetInertia();
    setPageProps({ errors: {} });
});

afterEach(cleanup);

const listRow = (id: number, over: Partial<ListRow> = {}): ListRow => ({
    id,
    row_number: id,
    name: `اسم تجريبي ${id}`,
    national_id_text: null,
    phone_text: null,
    phone_secondary_text: null,
    sector_text: null,
    region_text: null,
    gender_text: null,
    event_date: null,
    event_date_label: null,
    event_date_text: null,
    task_text: null,
    governorate_text: null,
    cut: [],
    status: 'ok',
    diff: [],
    wait: null,
    link: null,
    person: null,
    aid: null,
    ...over,
});

const linked = listRow(2, {
    link: { value: 'id', label: 'برقم الهوية' },
    person: { id: 9, name: 'سجل تجريبي', national_id: null, deleted: false },
    aid: { count: 0, last_date: null, hidden: false },
});

const waiting = listRow(3, {
    status: 'choose',
    wait: { value: 'possible_same', label: 'قد يكون مسجلاً في الهيكل' },
});

const missing = listRow(4, {
    status: 'missing',
    wait: { value: 'not_in_structure', label: 'غير موجود في الهيكل' },
});

const differing = listRow(5, {
    status: 'differs',
    diff: [{ field: 'phone_primary', label: 'الجوال' }],
    link: linked.link,
    person: linked.person,
});

function renderPage(
    rows: ListRow[],
    can: ComponentProps<typeof SavedListShow>['can'] = {
        manage: true,
        remove: true,
        export: true,
        aid: true,
    },
    at: { page: number; total: number } = { page: 1, total: rows.length },
) {
    render(
        <ConfirmProvider>
            <SavedListShow
                list={{
                    id: 1,
                    name: 'كشف تجريبي',
                    rows: rows.length,
                    people: 1,
                    differs: 1,
                    missing: 1,
                    choose: 1,
                    created_by: 'موظف تجريبي',
                    created_at: '26-12-2026',
                    ignored_count: 0,
                }}
                counts={{
                    rows: rows.length,
                    ok: 1,
                    differs: 1,
                    missing: 1,
                    choose: 1,
                    people: 1,
                }}
                filters={{ q: null, status: null, aid: null, per_page: 50 }}
                rows={{
                    data: rows,
                    page: at.page,
                    last_page: 1,
                    per_page: 50,
                    total: at.total,
                }}
                can={can}
            />
        </ConfirmProvider>,
    );
}

const button = (name: string | RegExp) =>
    screen.queryByRole('button', { name });

describe('SavedListShow', () => {
    it('offers each row the actions that fit its state', () => {
        renderPage([linked, waiting, missing, differing]);

        expect(button('فك الربط، السطر 2')).toBeTruthy();
        expect(button('اختيار صاحب الاسم، السطر 2')).toBeNull();
        expect(button('اختيار صاحب الاسم، السطر 3')).toBeTruthy();
        expect(button('فك الربط، السطر 3')).toBeNull();
        expect(button('إضافة إلى الهيكل، السطر 4')).toBeTruthy();
        expect(button('ربط بشخص موجود، السطر 4')).toBeTruthy();
        expect(button('مراجعة الاختلاف، السطر 5')).toBeTruthy();
        expect(button('تعديل بيانات السطر، السطر 2')).toBeTruthy();
        expect(screen.getByText('قد يكون مسجلاً في الهيكل')).toBeTruthy();
        expect(screen.getByText('يختلف:')).toBeTruthy();
    });

    it('filters the rows by the pressed count', () => {
        renderPage([linked]);

        fireEvent.click(button(/^غير موجود في الهيكل/)!);

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/saved-lists/1',
            { per_page: 50, status: 'missing' },
            expect.anything(),
        );
    });

    it.each([
        {
            name: 'إضافة غير الموجودين إلى الهيكل (1)',
            confirm: 'إضافة',
            url: '/saved-lists/1/missing',
            body: {},
        },
        {
            name: 'إكمال الناقص في الهيكل من الملف',
            confirm: 'إكمال',
            url: '/saved-lists/1/differences',
            body: { mode: 'fill' },
        },
        {
            name: 'إبقاء بيانات الهيكل للكل',
            confirm: 'إبقاء',
            url: '/saved-lists/1/differences',
            body: { mode: 'keep' },
        },
    ])('asks before «$name»', async ({ name, confirm, url, body }) => {
        renderPage([linked]);

        fireEvent.click(button(name)!);
        expect(inertia.router.post).not.toHaveBeenCalled();
        fireEvent.click(await screen.findByRole('button', { name: confirm }));

        await vi.waitFor(() =>
            expect(inertia.router.post).toHaveBeenCalledWith(
                url,
                body,
                expect.anything(),
            ),
        );
    });

    it('shows no action without the permissions', () => {
        renderPage([linked, waiting], {
            manage: false,
            remove: false,
            export: false,
            aid: false,
        });

        expect(button(/، السطر/)).toBeNull();
        expect(button(/إضافة غير الموجودين/)).toBeNull();
        expect(button('حذف الكشف')).toBeNull();
        expect(button('تعديل الاسم')).toBeNull();
        expect(button('تنزيل Excel')).toBeNull();
    });

    it('says that a removed record is deleted and gives it no link', () => {
        renderPage([
            { ...linked, person: { ...linked.person!, deleted: true } },
        ]);

        expect(screen.getByText('محذوف من الهيكل')).toBeTruthy();
        expect(screen.queryByRole('link', { name: /سجل تجريبي/ })).toBeNull();
    });

    it('asks for the last page when this one is past it', () => {
        renderPage([], undefined, { page: 2, total: 50 });

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/saved-lists/1',
            { per_page: 50, page: 1 },
            expect.anything(),
        );
    });

    it('asks before a row is removed', async () => {
        renderPage([linked]);

        fireEvent.click(button('حذف من الكشف، السطر 2')!);
        expect(inertia.router.delete).not.toHaveBeenCalled();
        fireEvent.click(await screen.findByRole('button', { name: 'حذف' }));

        await vi.waitFor(() =>
            expect(inertia.router.delete).toHaveBeenCalledWith(
                '/remove/2',
                expect.anything(),
            ),
        );
    });
});
