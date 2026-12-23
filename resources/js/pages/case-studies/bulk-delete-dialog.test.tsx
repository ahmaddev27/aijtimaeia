// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { inertia, resetInertia } from '@/test/inertia';
import '@/test/dom';
import { BulkDeleteDialog, describeBulkDelete } from './bulk-delete-dialog';
import { summarizeDelete } from './selection';
import type { SelectableRow } from './selection';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/case-studies', () => ({
    bulkDestroy: { url: () => '/case-studies/bulk-delete' },
}));

beforeEach(resetInertia);
afterEach(cleanup);

const row = (
    id: number,
    patch: Partial<SelectableRow> = {},
): SelectableRow => ({
    id,
    number: `${id}/2026`,
    governorate_id: 1,
    governorate: 'محافظة أ',
    currency: 'ILS',
    currency_label: 'شيكل',
    amount: '100.00',
    status: { value: 'disbursed', label: 'تم الصرف' },
    ...patch,
});
const pending = (id: number) =>
    row(id, {
        status: { value: 'pending', label: 'قيد الانتظار' },
        amount: null,
        currency: null,
        currency_label: null,
    });

const draw = (chosen: SelectableRow[]) =>
    render(
        <BulkDeleteDialog
            chosen={chosen}
            open
            onOpenChange={vi.fn()}
            onDone={vi.fn()}
        />,
    );

const confirm = () =>
    screen.getByRole('button', { name: 'حذف' }) as HTMLButtonElement;

describe('describeBulkDelete', () => {
    it('says the count and, for paid studies, that their money returns and their letters go', () => {
        const text = describeBulkDelete(
            summarizeDelete([pending(1), row(2), row(3)]),
        );

        expect(text).toContain('3 دراسة');
        expect(text).toContain('منها 2 «تم الصرف»');
        expect(text).toContain('الموازنة');
    });

    it('says how many letters will be deleted, counting a shared one once', () => {
        const letter = { id: 7, number: '7/2026' };
        const text = describeBulkDelete(
            summarizeDelete([
                row(1, { correspondence: letter }),
                row(2, { correspondence: letter }),
            ]),
        );

        expect(text).toContain('عدد المراسلات التي ستُحذف: 1');
    });

    it('says nothing about money when none is paid', () => {
        const text = describeBulkDelete(summarizeDelete([pending(1)]));

        expect(text).not.toContain('الموازنة');
    });
});

describe('BulkDeleteDialog', () => {
    it('deletes pending studies at once with no reason field', () => {
        draw([pending(1), pending(2)]);

        expect(screen.queryByLabelText('سبب الحذف')).toBeNull();

        fireEvent.click(confirm());

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/case-studies/bulk-delete',
            { ids: [1, 2] },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows the total per currency of the paid ones and requires one reason', () => {
        draw([
            row(1, { amount: '100.10' }),
            row(2, { amount: '50.00' }),
            row(3, {
                currency: 'USD',
                currency_label: 'دولار',
                amount: '7.00',
            }),
            pending(4),
        ]);

        expect(screen.getByText('حذف 4 دراسة؟')).toBeTruthy();
        expect(screen.getByText(/150\.10/)).toBeTruthy();
        expect(screen.getByText(/7\.00/)).toBeTruthy();
        expect(confirm().disabled).toBe(true);

        fireEvent.change(screen.getByLabelText('سبب الحذف'), {
            target: { value: '  سبب واحد  ' },
        });
        fireEvent.click(confirm());

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/case-studies/bulk-delete',
            { ids: [1, 2, 3, 4], reason: 'سبب واحد' },
            expect.anything(),
        );
    });
});
