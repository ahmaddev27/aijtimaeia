// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { ListRow, RowDifference } from '@/lib/saved-lists';
import { inertia, resetInertia } from '@/test/inertia';
import { DifferencesDialog } from './differences-dialog';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/saved-lists', () => ({ preview: {}, store: {} }));
vi.mock('@/routes/saved-lists/rows', () => ({
    candidates: {},
    differences: { url: () => '/differences' },
    search: {},
}));
vi.mock('@/routes/saved-lists/rows/differences', () => ({
    settle: { url: () => '/settle' },
}));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

beforeEach(resetInertia);

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const row: ListRow = {
    id: 4,
    row_number: 3,
    name: 'اسم تجريبي',
    national_id_text: null,
    phone_text: null,
    phone_secondary_text: null,
    governorate_text: null,
    sector_text: null,
    region_text: null,
    task_text: null,
    gender_text: null,
    event_date: null,
    event_date_label: null,
    event_date_text: null,
    cut: [],
    status: 'differs',
    diff: [],
    wait: null,
    link: null,
    person: null,
    aid: null,
};

const difference = (
    field: string,
    label: string,
    over: Partial<RowDifference> = {},
): RowDifference => ({
    field,
    label,
    file: 'قيمة الملف',
    structure: null,
    can_apply: true,
    why_not: null,
    ...over,
});

async function open(more: RowDifference[] = []) {
    const fields = [
        ...more,
        difference('region', 'المنطقة'),
        difference('org_task', 'المهمة التنظيمية', { structure: 'قيمة' }),
        difference('sector', 'القاطع', {
            can_apply: false,
            why_not: 'القاطع غير معروف',
        }),
    ];
    const fetchSpy = vi
        .fn()
        .mockResolvedValueOnce(new Response(JSON.stringify({ fields })));
    vi.stubGlobal('fetch', fetchSpy);
    render(<DifferencesDialog listId={1} row={row} onClose={() => {}} />);
    await screen.findByText('القاطع غير معروف');
}

const click = (name: string) =>
    fireEvent.click(screen.getByRole('button', { name }));

const applied = (apply: string[]) =>
    expect(inertia.router.put).toHaveBeenCalledWith(
        '/settle',
        { apply },
        expect.anything(),
    );

describe('DifferencesDialog', () => {
    it('takes from the file the ticked fields that can be applied', async () => {
        await open();

        expect(screen.getAllByRole('checkbox')).toHaveLength(2);
        fireEvent.click(screen.getByRole('checkbox', { name: 'المنطقة' }));
        click('اعتماد بيانات الملف');

        applied(['org_task']);
    });

    it('replaces a name or an ID of the registry only when the user ticks it', async () => {
        await open([
            difference('name', 'الاسم', { structure: 'الاسم الكامل' }),
            difference('national_id', 'رقم الهوية'),
        ]);

        const name = screen.getByRole('checkbox', { name: 'الاسم' });
        expect(name.getAttribute('aria-checked')).toBe('false');
        click('اعتماد بيانات الملف');

        applied(['national_id', 'region', 'org_task']);
    });

    it('keeps the registry as it is', async () => {
        await open();

        click('إبقاء بيانات الهيكل');

        applied([]);
    });
});
