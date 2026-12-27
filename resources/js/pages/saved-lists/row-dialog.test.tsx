// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { ListRow } from '@/lib/saved-lists';
import { inertia, resetInertia } from '@/test/inertia';
import { RowDialog } from './row-dialog';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/saved-lists', () => ({
    preview: {},
    store: {},
    update: {},
}));
vi.mock('@/routes/saved-lists/rows', () => ({
    candidates: {},
    differences: {},
    search: {},
    update: { url: () => '/row' },
}));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

beforeEach(resetInertia);

afterEach(cleanup);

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
    event_date: '2024-03-05',
    event_date_label: '05-03-2024',
    event_date_text: null,
    cut: [],
    status: 'missing',
    diff: [],
    wait: null,
    link: null,
    person: null,
    aid: null,
};

function open(onClose = vi.fn()) {
    render(<RowDialog listId={1} row={row} onClose={onClose} />);

    return onClose;
}

const type = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label), { target: { value } });

const save = () =>
    fireEvent.click(screen.getByRole('button', { name: 'حفظ' }));

const sent = (values: Record<string, string | null>) =>
    expect(inertia.router.patch).toHaveBeenCalledWith(
        '/row',
        expect.objectContaining(values),
        expect.anything(),
    );

type Refusal = { onError: (errors: Record<string, string>) => void };

describe('RowDialog', () => {
    it('sends every value of the row, an empty one as null', () => {
        open();

        type('جوال آخر', ' 123 ');
        save();

        sent({
            name: 'اسم تجريبي',
            phone_secondary_text: '123',
            sector_text: null,
            event_date: '2024-03-05',
        });
    });

    it.each([
        { name: 'a half-typed date', typed: '2024', value: '20-24' },
        { name: 'an impossible date', typed: '31022024', value: '31-02-2024' },
    ])('sends $name as typed, never as empty', ({ typed, value }) => {
        open();

        type('التاريخ', typed);
        save();

        sent({ event_date: value });
    });

    it('sends a full date as Y-m-d, and null for an emptied one', () => {
        open();

        type('التاريخ', '31122023');
        save();
        sent({ event_date: '2023-12-31' });

        type('التاريخ', '');
        save();
        sent({ event_date: null });
    });

    it('shows each refusal under its field and stays open', () => {
        inertia.router.patch.mockImplementation((...args: unknown[]) =>
            (args[2] as Refusal).onError({
                name: 'الاسم طويل',
                event_date: 'التاريخ المكتوب غير مقبول',
            }),
        );
        const onClose = open();

        save();

        expect(screen.getByText('الاسم طويل')).toBeTruthy();
        expect(screen.getByText('التاريخ المكتوب غير مقبول')).toBeTruthy();
        expect(onClose).not.toHaveBeenCalled();
    });
});
