// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { ListRow } from '@/lib/saved-lists';
import { inertia, resetInertia } from '@/test/inertia';
import { DateDialog, RenameDialog } from './list-dialogs';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/saved-lists', () => ({
    update: { url: (id: number) => `/saved-lists/${id}` },
}));
vi.mock('@/routes/saved-lists/rows', () => ({
    update: { url: () => '/row' },
}));

beforeEach(resetInertia);

afterEach(cleanup);

const row: ListRow = {
    id: 4,
    row_number: 3,
    name: 'اسم تجريبي',
    national_id_text: null,
    phone_text: null,
    event_date: '2024-03-05',
    event_date_label: '05-03-2024',
    event_date_text: null,
    task_text: null,
    governorate_text: null,
    cut: [],
    wait: null,
    link: null,
    person: null,
    aid: null,
};

function openDate(onClose = vi.fn()) {
    render(
        <DateDialog
            listId={1}
            row={row}
            dateLabel="تاريخ الاستشهاد"
            onClose={onClose}
        />,
    );

    return onClose;
}

type Answer = {
    onSuccess: () => void;
    onError: (errors: Record<string, string>) => void;
};

const answer = (reply: (options: Answer) => void) =>
    inertia.router.patch.mockImplementation((...args: unknown[]) =>
        reply(args[2] as Answer),
    );

const typeDate = (value: string) =>
    fireEvent.change(screen.getByLabelText('تاريخ الاستشهاد'), {
        target: { value },
    });

const save = () =>
    fireEvent.click(screen.getByRole('button', { name: 'حفظ' }));

const sentDate = (value: string | null) =>
    expect(inertia.router.patch).toHaveBeenCalledWith(
        '/row',
        { event_date: value },
        expect.anything(),
    );

describe('DateDialog', () => {
    it.each([
        { name: 'a half-typed date', typed: '2024', sent: '20-24' },
        { name: 'an impossible date', typed: '31022024', sent: '31-02-2024' },
    ])('sends $name as typed, never as empty', ({ typed, sent }) => {
        openDate();

        typeDate(typed);
        save();

        sentDate(sent);
    });

    it('sends null for an emptied field', () => {
        openDate();

        typeDate('');
        save();

        sentDate(null);
    });

    it('sends a full date as Y-m-d', () => {
        openDate();

        typeDate('31122023');
        save();

        sentDate('2023-12-31');
    });

    it('shows the refusal under the field and stays open', () => {
        answer((options) =>
            options.onError({ event_date: 'التاريخ المكتوب غير مقبول' }),
        );
        const onClose = openDate();

        save();

        expect(screen.getByText('التاريخ المكتوب غير مقبول')).toBeTruthy();
        expect(screen.getByRole('dialog')).toBeTruthy();
        expect(onClose).not.toHaveBeenCalled();
    });
});

describe('RenameDialog', () => {
    it('sends the new name and closes when it is accepted', () => {
        answer((options) => options.onSuccess());
        const onClose = vi.fn();
        render(<RenameDialog listId={1} name="كشف تجريبي" onClose={onClose} />);

        fireEvent.change(screen.getByRole('textbox'), {
            target: { value: 'كشف آخر' },
        });
        save();

        expect(inertia.router.patch).toHaveBeenCalledWith(
            '/saved-lists/1',
            { name: 'كشف آخر' },
            expect.anything(),
        );
        expect(onClose).toHaveBeenCalled();
    });
});
