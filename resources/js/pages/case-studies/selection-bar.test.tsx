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
});
