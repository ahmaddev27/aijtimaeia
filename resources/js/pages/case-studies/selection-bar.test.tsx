// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { setPageProps } from '@/test/inertia';
import { SelectionBar } from './selection-parts';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/admin/letter-settings', () => ({
    edit: () => ({ url: '/admin/letter-settings' }),
}));

afterEach(cleanup);

const send = () => screen.getByRole('button', { name: /^إرسال مراسلة/ });

describe('SelectionBar', () => {
    it('sends when the recipient is set', () => {
        setPageProps({ auth: { permissions: [] } });
        const onSend = vi.fn();
        render(
            <SelectionBar
                count={2}
                busy={false}
                recipientSet
                onSend={onSend}
                onClear={vi.fn()}
            />,
        );

        fireEvent.click(send());

        expect(onSend).toHaveBeenCalledTimes(1);
        expect(screen.queryByRole('note')).toBeNull();
    });

    it('disables the send button and says why while the recipient is not set', () => {
        setPageProps({ auth: { permissions: ['settings.manage'] } });
        const onSend = vi.fn();
        render(
            <SelectionBar
                count={1}
                busy={false}
                recipientSet={false}
                onSend={onSend}
                onClear={vi.fn()}
            />,
        );

        fireEvent.click(send());

        expect((send() as HTMLButtonElement).disabled).toBe(true);
        expect(onSend).not.toHaveBeenCalled();
        expect(screen.getByRole('note').textContent).toContain(
            'قبل تحديد المرسل إليه',
        );
        expect(screen.getByRole('link').getAttribute('href')).toBe(
            '/admin/letter-settings',
        );
    });

    it('shows «حذف المحدد» next to the send button, and delete stays on while the letter is blocked', () => {
        setPageProps({ auth: { permissions: [] } });
        const onSend = vi.fn();
        const onDelete = vi.fn();
        render(
            <SelectionBar
                count={3}
                busy={false}
                recipientSet
                canDelete
                sendBlocked="العملات مختلفة؛ لا تُجمع عملتان في مراسلة واحدة."
                onSend={onSend}
                onDelete={onDelete}
                onClear={vi.fn()}
            />,
        );

        expect((send() as HTMLButtonElement).disabled).toBe(true);
        expect(screen.getByRole('note').textContent).toContain('العملات');

        fireEvent.click(
            screen.getByRole('button', { name: 'حذف المحدد (3)' }),
        );

        expect(onDelete).toHaveBeenCalledTimes(1);
        expect(onSend).not.toHaveBeenCalled();
    });

    it('has no delete button for a user who may not delete', () => {
        setPageProps({ auth: { permissions: [] } });
        render(
            <SelectionBar
                count={1}
                busy={false}
                recipientSet
                onSend={vi.fn()}
                onClear={vi.fn()}
            />,
        );

        expect(
            screen.queryByRole('button', { name: /^حذف المحدد/ }),
        ).toBeNull();
    });
});
