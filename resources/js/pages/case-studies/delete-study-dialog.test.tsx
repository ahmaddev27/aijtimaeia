// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { inertia, resetInertia } from '@/test/inertia';
import '@/test/dom';
import { DeleteStudyDialog, describeDelete } from './delete-study-dialog';
import type { DeletedStudy } from './delete-study-dialog';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/case-studies', () => ({
    destroy: { url: (id: number) => `/case-studies/${id}` },
}));

beforeEach(resetInertia);
afterEach(cleanup);

const study = (patch: Partial<DeletedStudy> = {}): DeletedStudy => ({
    id: 9,
    status: 'pending',
    amount: null,
    currency_label: null,
    ...patch,
});
const disbursed = study({
    status: 'disbursed',
    amount: '250.50',
    currency_label: 'شيكل',
});

const draw = (value: DeletedStudy, fromList = false) =>
    render(
        <DeleteStudyDialog
            study={value}
            open
            onOpenChange={vi.fn()}
            fromList={fromList}
        />,
    );

const confirm = () =>
    screen.getByRole('button', { name: 'حذف' }) as HTMLButtonElement;

describe('describeDelete', () => {
    it('says the amount returns to its budget and the letter goes, for a disbursed study', () => {
        const text = describeDelete(disbursed);

        expect(text).toContain('250.50 شيكل');
        expect(text).toContain('الموازنة');
        expect(text).toContain('مراسلتها');
    });

    it('keeps the old wording for a study that was never disbursed', () => {
        expect(describeDelete(study())).toContain('رقم الصادر محجوزاً');
        expect(describeDelete(study({ status: 'rejected' }))).not.toContain(
            'الموازنة',
        );
    });
});

describe('DeleteStudyDialog', () => {
    it('asks for no reason for a pending study and deletes at once', () => {
        draw(study(), true);

        expect(screen.queryByLabelText('سبب الحذف')).toBeNull();

        fireEvent.click(confirm());

        expect(inertia.router.delete).toHaveBeenCalledWith(
            '/case-studies/9',
            expect.objectContaining({ data: { return: 'list' } }),
        );
    });

    it('requires the reason for a disbursed study and sends it trimmed', () => {
        draw(disbursed);

        expect(confirm().disabled).toBe(true);

        fireEvent.change(screen.getByLabelText('سبب الحذف'), {
            target: { value: '  رفض المساعدة  ' },
        });

        expect(confirm().disabled).toBe(false);

        fireEvent.click(confirm());

        expect(inertia.router.delete).toHaveBeenCalledWith(
            '/case-studies/9',
            expect.objectContaining({ data: { reason: 'رفض المساعدة' } }),
        );
    });

    it('keeps the confirm button off for a reason of spaces only', () => {
        draw(disbursed);

        fireEvent.change(screen.getByLabelText('سبب الحذف'), {
            target: { value: '   ' },
        });

        expect(confirm().disabled).toBe(true);
    });

    const fail = (errors: Record<string, string>) => {
        fireEvent.click(confirm());
        const [, options] = inertia.router.delete.mock.calls[0] as [
            string,
            { onError: (errors: Record<string, string>) => void },
        ];

        act(() => options.onError(errors));
    };

    it('keeps the dialog open and shows a refusal on status, such as a shared letter', () => {
        const onOpenChange = vi.fn();
        render(
            <DeleteStudyDialog
                study={disbursed}
                open
                onOpenChange={onOpenChange}
            />,
        );
        fireEvent.change(screen.getByLabelText('سبب الحذف'), {
            target: { value: 'سبب' },
        });

        fail({ status: 'مراسلتها تشمل دراسات أخرى' });

        expect(screen.getByText('مراسلتها تشمل دراسات أخرى')).toBeTruthy();
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('reloads the page when the server asks for a reason the dialog did not', () => {
        draw(study());

        fail({ reason: 'اكتب سبب حذف الدراسة.' });

        expect(screen.getByText('اكتب سبب حذف الدراسة.')).toBeTruthy();
        expect(inertia.router.reload).toHaveBeenCalledTimes(1);
    });
});
