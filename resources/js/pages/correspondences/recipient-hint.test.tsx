// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { setPageProps } from '@/test/inertia';
import { RECIPIENT_UNSET_MESSAGE, RecipientHint } from './recipient-hint';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/admin/letter-settings', () => ({
    edit: () => ({ url: '/admin/letter-settings' }),
}));

afterEach(cleanup);

describe('RecipientHint', () => {
    it('explains why and links to the letter settings for a user who may open them', () => {
        setPageProps({ auth: { permissions: ['settings.manage'] } });
        render(<RecipientHint />);

        expect(screen.getByRole('note').textContent).toContain(
            RECIPIENT_UNSET_MESSAGE,
        );
        expect(
            screen
                .getByRole('link', { name: 'فتح إعدادات الكتاب' })
                .getAttribute('href'),
        ).toBe('/admin/letter-settings');
    });

    it('shows no link to a user without the settings permission', () => {
        setPageProps({ auth: { permissions: ['correspondences.create'] } });
        render(<RecipientHint />);

        expect(screen.getByRole('note').textContent).toContain(
            RECIPIENT_UNSET_MESSAGE,
        );
        expect(screen.queryByRole('link')).toBeNull();
    });
});
