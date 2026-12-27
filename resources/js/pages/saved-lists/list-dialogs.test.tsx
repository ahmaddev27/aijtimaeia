// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { inertia, resetInertia } from '@/test/inertia';
import { RenameDialog } from './list-dialogs';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/saved-lists', () => ({
    update: { url: (id: number) => `/saved-lists/${id}` },
}));

beforeEach(resetInertia);

afterEach(cleanup);

type Answer = { onSuccess: () => void };

describe('RenameDialog', () => {
    it('sends the new name and closes when it is accepted', () => {
        inertia.router.patch.mockImplementation((...args: unknown[]) =>
            (args[2] as Answer).onSuccess(),
        );
        const onClose = vi.fn();
        render(<RenameDialog listId={1} name="كشف تجريبي" onClose={onClose} />);

        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'كشف آخر' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'حفظ' }));

        expect(inertia.router.patch).toHaveBeenCalledWith(
            '/saved-lists/1',
            { name: 'كشف آخر' },
            expect.anything(),
        );
        expect(onClose).toHaveBeenCalled();
    });
});
