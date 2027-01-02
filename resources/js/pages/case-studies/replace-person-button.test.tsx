// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { CLOSE_NAMES_DELAY_MS } from '@/hooks/use-close-names';
import '@/test/dom';
import { inertia, resetInertia } from '@/test/inertia';
import { ReplacePersonButton } from './replace-person-button';

const server = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes', () => ({ login: () => ({ url: '/login' }) }));
vi.mock('@/routes/case-studies', () => ({
    closeNames: { url: () => '/close-names' },
    lookupPerson: { url: () => '/lookup-person' },
}));
vi.mock('@/routes/case-studies/person', () => ({
    search: { url: (id: number) => `/case-studies/${id}/person-search` },
    update: { url: (id: number) => `/case-studies/${id}/person` },
}));
vi.mock('@/lib/case-study', async (original) => ({
    ...(await original<typeof import('@/lib/case-study')>()),
    postLookup: server.post,
}));

const row = {
    id: 9,
    full_name: 'اسم تجريبي بديل',
    national_id: null,
    phone_primary: null,
    governorate_id: null,
    relation: 'same',
    relation_label: 'مطابق',
};

beforeEach(() => {
    vi.useFakeTimers();
    resetInertia();
    server.post.mockReset().mockResolvedValue({ names: [row] });
});
afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

const open = () => {
    render(
        <ReplacePersonButton
            studyId={7}
            person={{ id: 3, name: 'اسم تجريبي أول' }}
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'استبدال الاسم' }));
};
const confirm = () =>
    screen.getByRole('button', {
        name: 'تأكيد الاستبدال',
    }) as HTMLButtonElement;

describe('ReplacePersonButton', () => {
    it('cannot be confirmed before a name is chosen', () => {
        open();

        expect(confirm().disabled).toBe(true);
    });

    it('shows the old and new name, then sends both ids', async () => {
        open();
        fireEvent.change(screen.getByLabelText('اكتب الاسم الجديد'), {
            target: { value: 'اسم تجريبي' },
        });
        await act(() => vi.advanceTimersByTimeAsync(CLOSE_NAMES_DELAY_MS));
        fireEvent.click(
            screen.getByRole('button', { name: `اختيار ${row.full_name}` }),
        );

        expect(screen.getByText('الاسم الحالي:')).toBeTruthy();
        expect(screen.getByText('الاسم الجديد:')).toBeTruthy();
        fireEvent.click(confirm());

        expect(server.post).toHaveBeenCalledWith(
            '/case-studies/7/person-search',
            { name: 'اسم تجريبي' },
            expect.anything(),
        );
        expect(inertia.router.put).toHaveBeenCalledWith(
            '/case-studies/7/person',
            { person_id: 9, seen_person_id: 3 },
            expect.anything(),
        );
    });
});
