// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { formatIsoDate, todayIso } from '@/lib/date-input';
import { inertia, resetInertia } from '@/test/inertia';
import '@/test/dom';
import { ApproveDialog } from './approve-dialog';
import { ReasonDialog } from './reason-dialog';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/disbursements', () => ({
    approve: { url: (id: number) => `/disbursements/${id}/approve` },
    reject: { url: (id: number) => `/disbursements/${id}/reject` },
    revert: { url: (id: number) => `/disbursements/${id}/revert` },
}));

vi.mock('@/routes/external-disbursements', () => ({
    approve: { url: (id: number) => `/external-disbursements/${id}/approve` },
    reject: { url: (id: number) => `/external-disbursements/${id}/reject` },
    revert: { url: (id: number) => `/external-disbursements/${id}/revert` },
}));

beforeEach(resetInertia);
afterEach(cleanup);

/** The options object Inertia receives as the third argument of `router.post`. */
const postOptions = () => inertia.router.post.mock.calls[0][2];

describe('ReasonDialog', () => {
    const open = (action: 'reject' | 'revert', onClose = vi.fn()) => {
        render(<ReasonDialog studyId={7} action={action} onClose={onClose} />);

        return onClose;
    };
    const submitButton = (name: string) =>
        screen.getByRole('button', { name }) as HTMLButtonElement;

    it('keeps the submit button disabled until a reason is typed', () => {
        open('reject');

        expect(submitButton('رفض الدراسة').disabled).toBe(true);

        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: '   ' },
        });
        expect(submitButton('رفض الدراسة').disabled).toBe(true);

        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'بيانات ناقصة' },
        });
        expect(submitButton('رفض الدراسة').disabled).toBe(false);
    });

    it('posts the reason to the reject route', () => {
        open('reject');
        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'بيانات ناقصة' },
        });

        fireEvent.click(submitButton('رفض الدراسة'));

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/disbursements/7/reject',
            { reason: 'بيانات ناقصة' },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('uses the revert route and wording for a revert', () => {
        open('revert');
        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'خطأ في الإدخال' },
        });

        fireEvent.click(submitButton('تأكيد التراجع'));

        expect(inertia.router.post.mock.calls[0][0]).toBe(
            '/disbursements/7/revert',
        );
    });

    it('posts a humanitarian case to its own reject route, with its own wording', () => {
        render(
            <ReasonDialog
                studyId={9}
                section="external"
                action="reject"
                onClose={vi.fn()}
            />,
        );
        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'بيانات ناقصة' },
        });

        fireEvent.click(submitButton('رفض الحالة'));

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/external-disbursements/9/reject',
            { reason: 'بيانات ناقصة' },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('posts a humanitarian revert to its own revert route', () => {
        render(
            <ReasonDialog
                studyId={9}
                section="external"
                action="revert"
                onClose={vi.fn()}
            />,
        );
        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'تصحيح' },
        });

        fireEvent.click(submitButton('تأكيد التراجع'));

        expect(inertia.router.post.mock.calls[0][0]).toBe(
            '/external-disbursements/9/revert',
        );
    });

    it('caps the reason at 500 characters', () => {
        open('reject');

        expect(screen.getByRole('textbox').getAttribute('maxlength')).toBe(
            '500',
        );
    });

    it('closes when the request succeeds and on cancel', () => {
        const onClose = open('reject');
        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'بيانات ناقصة' },
        });
        fireEvent.click(submitButton('رفض الدراسة'));

        act(() => postOptions().onSuccess());
        expect(onClose).toHaveBeenCalledTimes(1);

        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));
        expect(onClose).toHaveBeenCalledTimes(2);
    });

    it('shows the server error under the field', async () => {
        open('reject');
        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'بيانات ناقصة' },
        });
        fireEvent.click(submitButton('رفض الدراسة'));

        act(() => postOptions().onError({ reason: 'السبب مطلوب.' }));

        expect(await screen.findByText('السبب مطلوب.')).toBeTruthy();
    });
});

describe('ApproveDialog', () => {
    const currencies = [
        { value: 'USD', label: 'دولار' },
        { value: 'ILS', label: 'شيكل' },
    ];
    const open = (
        stored: { amount: string | null; currency: string | null } = {
            amount: null,
            currency: 'USD',
        },
        onOpenChange = vi.fn(),
    ) => {
        render(
            <ApproveDialog
                studyId={7}
                outgoingNumber="12/2026"
                {...stored}
                currencies={currencies}
                open
                onOpenChange={onOpenChange}
            />,
        );

        return onOpenChange;
    };
    const budget = {
        remaining: [
            { currency: 'USD', label: 'دولار', remaining: '200.00' },
            { currency: 'ILS', label: 'شيكل', remaining: '0.00' },
        ],
        governorates: [
            {
                id: 5,
                name: 'محافظة أخرى',
                remaining: [
                    { currency: 'USD', label: 'دولار', remaining: '10.00' },
                ],
            },
        ],
        funds: [
            {
                id: 3,
                name: 'صندوق تجريبي',
                remaining: [
                    { currency: 'USD', label: 'دولار', remaining: '20.00' },
                ],
            },
        ],
        warning: null,
    };
    const openWithBudget = () =>
        render(
            <ApproveDialog
                studyId={7}
                outgoingNumber="12/2026"
                amount={null}
                currency="USD"
                currencies={currencies}
                budget={budget}
                governorate="محافظة تجريبية"
                open
                onOpenChange={vi.fn()}
            />,
        );
    const chooseFund = (name: string) => {
        fireEvent.click(screen.getByLabelText('البند'));
        fireEvent.click(screen.getByRole('option', { name }));
    };

    const amountField = () => screen.getByLabelText(/المبلغ/) as HTMLInputElement;
    const submit = () =>
        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

    it('names the outgoing number and starts with an empty amount for a new study', () => {
        open();

        expect(screen.getByText(/12\/2026/)).toBeTruthy();
        expect(amountField().value).toBe('');
    });

    it('shows an error and sends nothing while the amount is missing', async () => {
        open();

        submit();

        expect(await screen.findByText('المبلغ مطلوب.')).toBeTruthy();
        expect(inertia.router.post).not.toHaveBeenCalled();
    });

    it('posts the amount and the currency to the approve route', () => {
        open();
        fireEvent.change(amountField(), { target: { value: '١٥٠٫٥' } });

        submit();

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/disbursements/7/approve',
            {
                amount: '150.5',
                currency: 'USD',
                budget_fund_id: null,
                budget_governorate_id: null,
                disbursed_on: todayIso(),
            },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('is pre-filled with the amount and currency an older study already has', () => {
        open({ amount: '150.00', currency: 'ILS' });

        expect(amountField().value).toBe('150');

        submit();

        expect(inertia.router.post.mock.calls[0][1]).toEqual({
            amount: '150',
            currency: 'ILS',
            budget_fund_id: null,
            budget_governorate_id: null,
            disbursed_on: todayIso(),
        });
    });

    describe('proposed amount', () => {
        const proposed = {
            amount: '200.50',
            currency: 'ILS',
            currency_label: 'شيكل',
        };
        const openProposed = () =>
            render(
                <ApproveDialog
                    studyId={7}
                    outgoingNumber="12/2026"
                    amount={null}
                    currency={null}
                    proposed={proposed}
                    currencies={currencies}
                    open
                    onOpenChange={vi.fn()}
                />,
            );

        it('opens pre-filled with the governorate proposal and says where it came from', () => {
            openProposed();

            expect(amountField().value).toBe('200.5');
            expect(
                screen.getByRole('note').textContent,
            ).toContain('المبلغ المقترح من المحافظة');
        });

        it('keeps the proposal line while the committee types another amount and posts that amount', () => {
            openProposed();
            fireEvent.change(amountField(), { target: { value: '150' } });

            expect(screen.getByRole('note').textContent).toContain('200.5');

            submit();

            expect(inertia.router.post.mock.calls[0][1]).toEqual({
                amount: '150',
                currency: 'ILS',
                budget_fund_id: null,
                budget_governorate_id: null,
                disbursed_on: todayIso(),
            });
        });
    });

    describe('budget warning', () => {
        it('warns while the typed amount is more than what is left in its currency, and still allows the disbursement', () => {
            openWithBudget();

            fireEvent.change(amountField(), { target: { value: '250' } });

            expect(screen.getByRole('alert').textContent).toContain(
                'أكبر من المتبقي',
            );
            submit();
            expect(inertia.router.post).toHaveBeenCalledWith(
                '/disbursements/7/approve',
                {
                    amount: '250',
                    currency: 'USD',
                    budget_fund_id: null,
                    budget_governorate_id: null,
                    disbursed_on: todayIso(),
                },
                expect.objectContaining({ preserveScroll: true }),
            );
        });

        it('stays quiet when the amount fits, equals what is left, or is not a number yet', () => {
            openWithBudget();

            for (const value of ['150', '200', '200.00', '']) {
                fireEvent.change(amountField(), { target: { value } });
                expect(screen.queryByRole('alert')).toBeNull();
            }
        });
    });

    describe('budget line', () => {
        it('defaults to the governorate and posts no fund', () => {
            openWithBudget();
            fireEvent.change(amountField(), { target: { value: '5' } });

            expect(screen.getByLabelText('البند').textContent).toContain(
                'محافظة تجريبية',
            );
            submit();
            expect(inertia.router.post.mock.calls[0][1]).toEqual({
                amount: '5',
                currency: 'USD',
                budget_fund_id: null,
                budget_governorate_id: null,
                disbursed_on: todayIso(),
            });
        });

        it('posts the id of the chosen fund', () => {
            openWithBudget();
            fireEvent.change(amountField(), { target: { value: '5' } });

            chooseFund('صندوق تجريبي');
            submit();

            expect(inertia.router.post.mock.calls[0][1]).toEqual({
                amount: '5',
                currency: 'USD',
                budget_fund_id: 3,
                budget_governorate_id: null,
                disbursed_on: todayIso(),
            });
        });

        it('lists the own governorate, then the other governorates, then the funds', () => {
            openWithBudget();

            fireEvent.click(screen.getByLabelText('البند'));

            expect(
                screen.getAllByRole('option').map((option) => option.textContent),
            ).toEqual(['محافظة تجريبية', 'محافظة أخرى', 'صندوق تجريبي']);
        });

        it('posts the id of the chosen governorate and no fund', () => {
            openWithBudget();
            fireEvent.change(amountField(), { target: { value: '5' } });

            chooseFund('محافظة أخرى');
            submit();

            expect(inertia.router.post.mock.calls[0][1]).toEqual({
                amount: '5',
                currency: 'USD',
                budget_fund_id: null,
                budget_governorate_id: 5,
                disbursed_on: todayIso(),
            });
        });

        it('warns against what is left of the chosen governorate', () => {
            openWithBudget();
            fireEvent.change(amountField(), { target: { value: '50' } });
            expect(screen.queryByRole('alert')).toBeNull();

            chooseFund('محافظة أخرى');

            expect(screen.getByRole('alert').textContent).toContain(
                'موازنة البند',
            );
        });

        it('warns against what is left of the chosen line', () => {
            openWithBudget();
            fireEvent.change(amountField(), { target: { value: '50' } });
            expect(screen.queryByRole('alert')).toBeNull();

            chooseFund('صندوق تجريبي');

            expect(screen.getByRole('alert').textContent).toContain(
                'موازنة البند',
            );
        });

        it('hides the select with no governorate and no funds to offer', () => {
            render(
                <ApproveDialog
                    studyId={7}
                    outgoingNumber="12/2026"
                    amount={null}
                    currency="USD"
                    currencies={currencies}
                    budget={null}
                    governorate={null}
                    open
                    onOpenChange={vi.fn()}
                />,
            );

            expect(screen.queryByLabelText('البند')).toBeNull();
        });

        it('offers the funds and a note when there is no governorate', () => {
            render(
                <ApproveDialog
                    studyId={7}
                    outgoingNumber="12/2026"
                    amount={null}
                    currency="USD"
                    currencies={currencies}
                    budget={{
                        remaining: [],
                        warning: null,
                        governorates: [],
                        funds: [{ id: 3, name: 'صندوق تجريبي', remaining: [] }],
                    }}
                    governorate={null}
                    open
                    onOpenChange={vi.fn()}
                />,
            );

            expect(screen.getByLabelText('البند')).toBeTruthy();
            expect(screen.getByRole('note').textContent).toContain(
                'لا توجد محافظة',
            );
        });
    });

    it('shows the server error under the field and stays open', async () => {
        const onOpenChange = open();
        fireEvent.change(amountField(), { target: { value: '5' } });
        submit();

        act(() => postOptions().onError({ amount: 'المبلغ غير صحيح.' }));

        expect(await screen.findByText('المبلغ غير صحيح.')).toBeTruthy();
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('closes when the request succeeds', () => {
        const onOpenChange = open();
        fireEvent.change(amountField(), { target: { value: '5' } });
        submit();

        act(() => postOptions().onSuccess());

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('starts from the study as it is now each time it opens', async () => {
        const props = {
            studyId: 7,
            outgoingNumber: '12/2026',
            currencies,
            onOpenChange: vi.fn(),
        };
        const { rerender } = render(
            <ApproveDialog {...props} amount="150.00" currency="ILS" open />,
        );
        submit();
        fireEvent.change(amountField(), { target: { value: '' } });
        submit();
        expect(await screen.findByText('المبلغ مطلوب.')).toBeTruthy();

        rerender(
            <ApproveDialog {...props} amount="150.00" currency="ILS" open={false} />,
        );
        rerender(<ApproveDialog {...props} amount={null} currency={null} open />);

        expect(amountField().value).toBe('');
        expect(screen.queryByText('المبلغ مطلوب.')).toBeNull();
    });

    it('ignores a close request while the request is in flight', () => {
        const onOpenChange = open();
        fireEvent.change(amountField(), { target: { value: '5' } });
        submit();

        act(() => postOptions().onStart());
        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));

        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('posts the picked day of the payment', () => {
        open({ amount: '150.00', currency: 'ILS' });

        const day = screen.getByLabelText<HTMLInputElement>('تاريخ الصرف');
        expect(day.value).toBe(formatIsoDate(todayIso()));
        fireEvent.change(day, { target: { value: '05032026' } });
        submit();

        expect(inertia.router.post.mock.calls[0][1]).toMatchObject({
            disbursed_on: '2026-03-05',
        });
    });
});

describe('ApproveDialog for a humanitarian case', () => {
    const budget = {
        remaining: [],
        governorates: [{ id: 6, name: 'محافظة أخرى', remaining: [] }],
        funds: [{ id: 4, name: 'صندوق تجريبي', remaining: [] }],
        warning: null,
    };
    const open = () =>
        render(
            <ApproveDialog
                studyId={9}
                section="external"
                outgoingNumber="5/2026"
                amount="150.00"
                currency="USD"
                currencies={[]}
                summary="150 دولار"
                budget={budget}
                governorate="محافظة تجريبية"
                open
                onOpenChange={vi.fn()}
            />,
        );

    it('shows the amount read-only and posts the chosen fund', () => {
        open();

        expect(screen.queryByLabelText(/المبلغ/)).toBeNull();
        expect(screen.getAllByText(/150 دولار/).length).toBeGreaterThan(0);

        fireEvent.click(screen.getByLabelText('البند'));
        fireEvent.click(screen.getByRole('option', { name: 'صندوق تجريبي' }));
        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/external-disbursements/9/approve',
            { budget_fund_id: 4, budget_governorate_id: null },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('posts the chosen governorate of another line', () => {
        open();

        fireEvent.click(screen.getByLabelText('البند'));
        fireEvent.click(screen.getByRole('option', { name: 'محافظة أخرى' }));
        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

        expect(inertia.router.post.mock.calls[0][1]).toEqual({
            budget_fund_id: null,
            budget_governorate_id: 6,
        });
    });

    it('posts a null fund while the governorate stays chosen', () => {
        open();

        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

        expect(inertia.router.post.mock.calls[0][1]).toEqual({
            budget_fund_id: null,
            budget_governorate_id: null,
        });
    });
});
