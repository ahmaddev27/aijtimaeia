// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import { WIPE_WORD, WipeAuditButton } from '@/pages/admin/audit/wipe-button';
import '@/test/dom';

afterEach(cleanup);

const flush = () => act(async () => {});

function setup(wipe: { total: number } | null, resume = false) {
    const onWipe = vi.fn();
    render(
        <ConfirmProvider>
            <WipeAuditButton wipe={wipe} onWipe={onWipe} resume={resume} />
        </ConfirmProvider>,
    );

    return onWipe;
}

const openModal = () =>
    fireEvent.click(screen.getByRole('button', { name: 'تفريغ سجل التدقيق' }));

const confirmButton = () =>
    screen
        .getAllByRole('button', { name: 'تفريغ سجل التدقيق' })
        .find((button) => button.closest('[role="alertdialog"]')) as HTMLElement;

describe('WipeAuditButton', () => {
    it('shows nothing for a user who may not wipe', () => {
        setup(null);

        expect(screen.queryByRole('button')).toBeNull();
    });

    it('shows the button for the super admin', () => {
        setup({ total: 12 });

        expect(
            screen.getByRole('button', { name: 'تفريغ سجل التدقيق' }),
        ).toBeTruthy();
    });

    it('states the count and that it cannot be undone', async () => {
        setup({ total: 1234 });
        openModal();
        await flush();

        const dialog = screen.getByRole('alertdialog');
        expect(dialog.textContent).toContain('1,234');
        expect(dialog.textContent).toContain('لا يمكن التراجع');
    });

    it('keeps the confirm button disabled until the exact word is typed', async () => {
        const onWipe = setup({ total: 3 });
        openModal();
        await flush();

        expect(confirmButton().hasAttribute('disabled')).toBe(true);

        const field = screen.getByLabelText(/للتأكيد اكتب كلمة/);
        fireEvent.change(field, { target: { value: 'تفريغ سجل' } });
        expect(confirmButton().hasAttribute('disabled')).toBe(true);

        fireEvent.change(field, { target: { value: WIPE_WORD } });
        expect(confirmButton().hasAttribute('disabled')).toBe(false);

        fireEvent.click(confirmButton());
        await flush();
        expect(onWipe).toHaveBeenCalledTimes(1);
    });

    it('does not wipe when the user cancels', async () => {
        const onWipe = setup({ total: 3 });
        openModal();
        await flush();
        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));
        await flush();

        expect(onWipe).not.toHaveBeenCalled();
    });

    it('opens the dialog by itself after the password was confirmed, and still waits for the click', async () => {
        const onWipe = setup({ total: 3 }, true);
        await flush();

        expect(screen.getByRole('alertdialog')).toBeTruthy();
        expect(onWipe).not.toHaveBeenCalled();
    });
});
