// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { inertia, resetInertia } from '@/test/inertia';
import '@/test/dom';
import { DeleteCaseDialog, describeDelete } from './delete-case-dialog';
import type { DeletedCase } from './delete-case-dialog';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/external-cases', () => ({
    destroy: { url: (id: number) => `/external-cases/${id}` },
}));

beforeEach(resetInertia);
afterEach(cleanup);

const row = (patch: Partial<DeletedCase> = {}): DeletedCase => ({
    id: 9,
    status: 'governorate_approved',
    amount: null,
    currency_label: null,
    in_batch: false,
    ...patch,
});
const disbursed = row({
    status: 'disbursed',
    amount: '250.50',
    currency_label: 'شيكل',
    in_batch: true,
});

const draw = (value: DeletedCase, fromList = false) =>
    render(
        <DeleteCaseDialog
            row={value}
            open
            onOpenChange={vi.fn()}
            fromList={fromList}
        />,
    );

const confirm = () =>
    screen.getByRole('button', { name: 'حذف' }) as HTMLButtonElement;

describe('describeDelete', () => {
    it('says the amount returns to its budget and the letter goes, for a disbursed case', () => {
        const text = describeDelete(disbursed);

        expect(text).toContain('250.50 شيكل');
        expect(text).toContain('الموازنة');
        expect(text).toContain('مراسلتها');
    });

    it('says a case in a batch leaves it, and keeps the reserved number note for every status', () => {
        expect(
            describeDelete(row({ status: 'in_batch', in_batch: true })),
        ).toContain('تخرج من كشفها');
        expect(
            describeDelete(row({ status: 'rejected', in_batch: true })),
        ).toContain('آخر حالاته');
        expect(describeDelete(row({ status: 'in_batch' }))).not.toContain(
            'تخرج من كشفها',
        );
        expect(describeDelete(row())).toContain('رقم الصادر محجوزاً');
        expect(describeDelete(row({ status: 'rejected' }))).not.toContain(
            'الموازنة',
        );
    });
});

describe('DeleteCaseDialog', () => {
    it('asks for no reason for a case that was not disbursed and deletes at once', () => {
        draw(row({ status: 'in_batch', in_batch: true }), true);

        expect(screen.queryByLabelText('سبب الحذف')).toBeNull();

        fireEvent.click(confirm());

        expect(inertia.router.delete).toHaveBeenCalledWith(
            '/external-cases/9',
            expect.objectContaining({ data: { return: 'list' } }),
        );
    });

    it('requires the reason for a disbursed case and sends it trimmed', () => {
        draw(disbursed);

        expect(confirm().disabled).toBe(true);

        fireEvent.change(screen.getByLabelText('سبب الحذف'), {
            target: { value: '  خطأ في الإدخال  ' },
        });

        expect(confirm().disabled).toBe(false);

        fireEvent.click(confirm());

        expect(inertia.router.delete).toHaveBeenCalledWith(
            '/external-cases/9',
            expect.objectContaining({ data: { reason: 'خطأ في الإدخال' } }),
        );
    });

    it('keeps the confirm button off for a reason of spaces only', () => {
        draw(disbursed);

        fireEvent.change(screen.getByLabelText('سبب الحذف'), {
            target: { value: '   ' },
        });

        expect(confirm().disabled).toBe(true);
    });

    it('keeps the dialog open and shows a refusal from the server', () => {
        const onOpenChange = vi.fn();
        render(
            <DeleteCaseDialog
                row={disbursed}
                open
                onOpenChange={onOpenChange}
            />,
        );
        fireEvent.change(screen.getByLabelText('سبب الحذف'), {
            target: { value: 'سبب' },
        });
        fireEvent.click(confirm());
        const [, options] = inertia.router.delete.mock.calls[0] as [
            string,
            { onError: (errors: Record<string, string>) => void },
        ];

        act(() => options.onError({ status: 'مراسلتها تشمل حالات أخرى' }));

        expect(screen.getByText('مراسلتها تشمل حالات أخرى')).toBeTruthy();
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
