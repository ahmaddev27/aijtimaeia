// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import { useConfirm } from '@/hooks/use-confirm';
import '@/test/dom';

afterEach(cleanup);

const answers: boolean[] = [];

function Asker() {
    const confirm = useConfirm();

    return (
        <button
            type="button"
            onClick={() =>
                void confirm({
                    title: 'حذف السجل',
                    confirmLabel: 'حذف',
                    tone: 'destructive',
                }).then((answer) => answers.push(answer))
            }
        >
            اسأل
        </button>
    );
}

function setup() {
    answers.length = 0;
    render(
        <ConfirmProvider>
            <Asker />
        </ConfirmProvider>,
    );
    fireEvent.click(screen.getByRole('button', { name: 'اسأل' }));
}

const flush = () => act(async () => {});

describe('useConfirm', () => {
    it('resolves true when the user confirms', async () => {
        setup();
        fireEvent.click(screen.getByRole('button', { name: 'حذف' }));
        await flush();

        expect(answers).toEqual([true]);
    });

    it('resolves false when the user cancels', async () => {
        setup();
        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));
        await flush();

        expect(answers).toEqual([false]);
    });

    it('resolves false on Escape', async () => {
        setup();
        fireEvent.keyDown(screen.getByRole('alertdialog'), { key: 'Escape' });
        await flush();

        expect(answers).toEqual([false]);
    });

    it('throws a clear error without a provider', () => {
        expect(() => render(<Asker />)).toThrow('ConfirmProvider');
    });

    it('resolves false when the provider unmounts with a question open', async () => {
        const view = render(
            <ConfirmProvider>
                <Asker />
            </ConfirmProvider>,
        );
        answers.length = 0;
        fireEvent.click(screen.getByRole('button', { name: 'اسأل' }));
        view.unmount();
        await flush();

        expect(answers).toEqual([false]);
    });
});
