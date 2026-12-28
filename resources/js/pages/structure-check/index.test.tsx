// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type {
    StructureCheckResponse,
    StructureRow,
} from '@/lib/structure-check';
import StructureCheckPage from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/routes/structure-check', () => ({
    index: () => '/structure-check',
    check: { url: () => '/structure-check/check' },
    exportMethod: { url: () => '/structure-check/export' },
}));
vi.mock('@/routes/persons', () => ({
    show: { url: (id: number) => `/persons/${id}` },
}));
vi.mock('@/routes/saved-lists', () => ({ preview: {}, store: {} }));
vi.mock('@/routes/saved-lists/rows', () => ({
    candidates: {},
    differences: {},
    search: {},
}));
vi.mock('@/routes/sheet-check', () => ({ check: {} }));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const row = (
    number: number,
    over: Partial<StructureRow> = {},
): StructureRow => ({
    row: number,
    name: `اسم تجريبي ${number}`,
    national_id: null,
    status: { value: 'ok', label: 'مطابق' },
    id_check: { value: 'missing', label: 'غير مذكورة في الملف' },
    name_check: { value: 'same', label: 'مطابق' },
    reason: null,
    person: null,
    registry_name: null,
    fields: [],
    differing: [],
    candidates: [],
    outside: [],
    more: 0,
    repeated: [],
    repeated_count: 0,
    ...over,
});

const differing = row(2, {
    status: { value: 'differs', label: 'فيه اختلاف' },
    fields: [
        {
            field: 'governorate',
            label: 'المحافظة',
            state: 'differs',
            state_label: 'مختلف',
            file: 'محافظة الملف',
            registry: 'محافظة السجل',
        },
    ],
    differing: ['governorate'],
});

const unknown = row(3, {
    status: { value: 'missing', label: 'غير موجود في الهيكل' },
});

const answer: StructureCheckResponse = {
    file_sha256: 'a'.repeat(64),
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
        },
    },
    needs_columns: false,
    summary: {
        rows: 2,
        ok: 0,
        differs: 1,
        missing: 1,
        choose: 0,
        repeated: 0,
        ignored: 0,
    },
    field_differences: [{ field: 'governorate', label: 'المحافظة', count: 1 }],
    ignored: [],
    rows: [differing, unknown],
};

const upload = new File(['x'], 'list.xlsx');

async function checked(canExport = true) {
    vi.stubGlobal(
        'fetch',
        vi.fn().mockResolvedValue(new Response(JSON.stringify(answer))),
    );
    render(
        <StructureCheckPage
            canExport={canExport}
            maxBytes={5 * 1024 * 1024}
            maxRows={5000}
        />,
    );
    fireEvent.change(document.querySelector('#sheet-file')!, {
        target: { files: [upload] },
    });
    fireEvent.click(screen.getByRole('button', { name: 'فحص الكشف' }));
    await screen.findByRole('heading', { name: 'نتيجة الفحص' });
}

const table = () => within(screen.getByRole('table'));

describe('StructureCheckPage', () => {
    it('asks for a file before anything is sent', () => {
        const fetchSpy = vi.fn();
        vi.stubGlobal('fetch', fetchSpy);
        render(<StructureCheckPage canExport maxBytes={10} maxRows={5000} />);

        fireEvent.click(screen.getByRole('button', { name: 'فحص الكشف' }));

        expect(screen.getByText('اختر ملف Excel.')).toBeTruthy();
        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('shows the file value beside the registry value', async () => {
        await checked();

        expect(table().getByText(/محافظة الملف/)).toBeTruthy();
        expect(table().getByText(/محافظة السجل/)).toBeTruthy();
    });

    it('filters by a count card and by a differing field', async () => {
        await checked();

        fireEvent.click(
            screen.getByRole('button', { name: /^غير موجود في الهيكل/ }),
        );
        expect(table().queryByText('اسم تجريبي 2')).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: /^اختلاف المحافظة/ }),
        );
        expect(table().getByText('اسم تجريبي 2')).toBeTruthy();
        expect(table().queryByText('اسم تجريبي 3')).toBeNull();
    });

    it('offers the download only with the permission', async () => {
        await checked(false);

        expect(
            screen.queryByRole('button', { name: 'تنزيل Excel' }),
        ).toBeNull();
    });
});
