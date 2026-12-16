// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { inertia, resetInertia } from '@/test/inertia';
import '@/test/dom';
import { RepeatButton } from './repeat-button';
import type { StudyRepeat } from './repeat-button';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/case-studies', () => ({
    create: (options: { query: { from: number } }) => ({
        url: `/case-studies/create?from=${options.query.from}`,
    }),
    repeat: { url: (id: number) => `/case-studies/${id}/repeat` },
    show: (id: number) => ({ url: `/case-studies/${id}` }),
}));

beforeEach(resetInertia);
afterEach(() => {
    cleanup();
    window.history.replaceState(null, '', '/');
});

const repeat: StudyRepeat = {
    mode: 'dialog',
    complete: true,
    today: '15-12-2026',
    source: {
        number: '12/2026',
        date: '01-12-2026',
        amount: '150.00',
        currency: 'USD',
        currency_label: 'دولار',
        budget_fund_id: null,
        budget_governorate_id: null,
    },
    currencies: [
        { value: 'USD', label: 'دولار' },
        { value: 'ILS', label: 'شيكل' },
    ],
    governorate: 'محافظة تجريبية',
    disbursed_count: 2,
    pending: null,
};

const budget = {
    remaining: [],
    governorates: [],
    funds: [],
    warning: null,
};

const openDialog = (value: StudyRepeat = repeat, loaded = true) => {
    render(
        <RepeatButton
            study={{ id: 7 }}
            repeat={value}
            budget={loaded ? budget : undefined}
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'صرف جديد' }));
};
const amountField = () => screen.getByLabelText(/المبلغ/) as HTMLInputElement;
const submit = () =>
    fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

describe('RepeatButton dialog', () => {
    it('starts from the last amount and links to the filled form', () => {
        openDialog();

        expect(screen.getByText('صرف جديد لنفس الشخص')).toBeTruthy();
        expect(amountField().value).toBe('150');
        expect(screen.getByText(/12\/2026/)).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'تعديل البيانات أولاً' })
                .getAttribute('href'),
        ).toBe('/case-studies/create?from=7');
    });

    it('posts only the amount, the currency and the line', () => {
        openDialog();
        fireEvent.change(amountField(), { target: { value: '90' } });
        submit();

        expect(inertia.router.post).toHaveBeenCalledTimes(1);
        expect(inertia.router.post.mock.calls[0][0]).toBe(
            '/case-studies/7/repeat',
        );
        expect(inertia.router.post.mock.calls[0][1]).toEqual({
            amount: '90',
            currency: 'USD',
            budget_fund_id: null,
            budget_governorate_id: null,
            seen_disbursements: 2,
        });
    });

    it('asks for the budget when it opens and waits for it', () => {
        openDialog(repeat, false);

        expect(inertia.router.reload).toHaveBeenCalledWith(
            expect.objectContaining({ only: ['repeat_budget'] }),
        );
        expect(screen.getByText('جارٍ تحميل رصيد البند…')).toBeTruthy();
        expect(
            (
                screen.getByRole('button', {
                    name: 'تأكيد الصرف',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it.each(['onHttpException', 'onNetworkError'])(
        'shows an error and a retry button when the balance fails (%s), and loads again on retry',
        (callback) => {
            openDialog(repeat, false);
            act(() => inertia.router.reload.mock.calls[0][0][callback]());

            expect(screen.getByText('تعذّر تحميل رصيد البند')).toBeTruthy();
            expect(screen.queryByText('جارٍ تحميل رصيد البند…')).toBeNull();
            expect(
                (
                    screen.getByRole('button', {
                        name: 'تأكيد الصرف',
                    }) as HTMLButtonElement
                ).disabled,
            ).toBe(true);
            expect(inertia.router.reload).toHaveBeenCalledTimes(1);

            fireEvent.click(
                screen.getByRole('button', { name: 'إعادة المحاولة' }),
            );

            expect(inertia.router.reload).toHaveBeenCalledTimes(2);
            expect(screen.getByText('جارٍ تحميل رصيد البند…')).toBeTruthy();
            expect(screen.queryByText('تعذّر تحميل رصيد البند')).toBeNull();
        },
    );

    it('shows a refusal under a key the dialog has no field for', () => {
        openDialog();
        submit();
        act(() =>
            inertia.router.post.mock.calls[0][2].onError({
                person_id: 'الشخص المحدد محذوف من السجل.',
            }),
        );

        expect(screen.getByText('الشخص المحدد محذوف من السجل.')).toBeTruthy();
    });

    it('shows the stale-dialog refusal', () => {
        openDialog();
        submit();
        act(() =>
            inertia.router.post.mock.calls[0][2].onError({
                repeat: 'سُجّل صرف لهذا الشخص بعد فتح هذه الصفحة.',
            }),
        );

        expect(screen.getByText(/سُجّل صرف لهذا الشخص/)).toBeTruthy();
    });

    it('sends nothing while the amount is empty', () => {
        openDialog();
        fireEvent.change(amountField(), { target: { value: '' } });
        submit();

        expect(inertia.router.post).not.toHaveBeenCalled();
        expect(screen.getByText('المبلغ مطلوب.')).toBeTruthy();
    });

    it('blocks a second submit while the first is processing', () => {
        openDialog();
        submit();
        act(() => inertia.router.post.mock.calls[0][2].onStart());
        submit();

        expect(inertia.router.post).toHaveBeenCalledTimes(1);
    });

    it('warns about a pending study of the same person with a link to it', () => {
        openDialog({ ...repeat, pending: { id: 9, number: '15/2026' } });

        expect(screen.getByText('لهذا الشخص دراسة قيد الانتظار')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: /15\/2026/ }).getAttribute('href'),
        ).toBe('/case-studies/9');
    });

    it('opens at once for ?repeat=1', () => {
        window.history.replaceState(null, '', '/?repeat=1');
        render(<RepeatButton study={{ id: 7 }} repeat={repeat} />);

        expect(screen.getByText('صرف جديد لنفس الشخص')).toBeTruthy();
    });
});

describe('RepeatButton form mode', () => {
    it('links to the filled form and opens it at once for ?repeat=1', () => {
        window.history.replaceState(null, '', '/?repeat=1');
        render(
            <RepeatButton
                study={{ id: 7 }}
                repeat={{ ...repeat, mode: 'form', complete: false }}
            />,
        );

        expect(
            screen
                .getByRole('link', { name: 'صرف جديد' })
                .getAttribute('href'),
        ).toBe('/case-studies/create?from=7');
        expect(inertia.router.visit).toHaveBeenCalledWith(
            '/case-studies/create?from=7',
            { replace: true },
        );
    });
});
