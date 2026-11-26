// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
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
    const open = (onOpenChange = vi.fn()) => {
        render(
            <ApproveDialog
                studyId={7}
                outgoingNumber="12/2026"
                open
                onOpenChange={onOpenChange}
            />,
        );

        return onOpenChange;
    };

    it('names the outgoing number and posts the explicit confirmation', () => {
        open();

        expect(screen.getByText(/12\/2026/)).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

        expect(inertia.router.post).toHaveBeenCalledWith(
            '/disbursements/7/approve',
            { confirm: true },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('closes once the request finishes', () => {
        const onOpenChange = open();
        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

        act(() => postOptions().onFinish());

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('ignores a close request while the request is in flight', () => {
        const onOpenChange = open();
        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الصرف' }));

        act(() => postOptions().onStart());
        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));

        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
