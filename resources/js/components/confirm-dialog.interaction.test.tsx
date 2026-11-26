// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ConfirmDialog } from '@/components/confirm-dialog';
import '@/test/dom';

afterEach(cleanup);

function setup(processing = false) {
    const onConfirm = vi.fn();
    const onOpenChange = vi.fn();

    render(
        <ConfirmDialog
            open
            onOpenChange={onOpenChange}
            onConfirm={onConfirm}
            title="حذف السجل"
            confirmLabel="حذف"
            processing={processing}
        />,
    );

    return { onConfirm, onOpenChange };
}

describe('ConfirmDialog interaction', () => {
    it('confirms only when the confirm button is pressed', () => {
        const { onConfirm, onOpenChange } = setup();

        expect(onConfirm).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'حذف' }));

        expect(onConfirm).toHaveBeenCalledTimes(1);
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('closes without confirming on cancel', () => {
        const { onConfirm, onOpenChange } = setup();

        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onConfirm).not.toHaveBeenCalled();
    });

    it('does not close on Escape while the request is in flight', () => {
        const { onOpenChange } = setup(true);

        fireEvent.keyDown(screen.getByRole('alertdialog'), { key: 'Escape' });

        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('closes on Escape when idle', () => {
        const { onOpenChange } = setup();

        fireEvent.keyDown(screen.getByRole('alertdialog'), { key: 'Escape' });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
