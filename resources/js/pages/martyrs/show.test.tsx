// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import '@/test/dom';
import { resetInertia, setPageProps } from '@/test/inertia';
import MartyrShow from './show';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (key: keyof T, value: string) =>
                    setData((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
                reset: vi.fn(),
                clearErrors: vi.fn(),
                post,
            };
        },
    };
});

vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));

vi.mock('@/routes/martyrs', () => ({
    index: () => '/martyrs',
    show: (id: number) => `/martyrs/${id}`,
    edit: (id: number) => `/martyrs/${id}/edit`,
}));

vi.mock('@/routes/martyrs/updates', () => ({
    approve: { url: (id: number) => `/martyrs/updates/${id}/approve` },
    reject: { url: (id: number) => `/martyrs/updates/${id}/reject` },
}));

const pending = {
    id: 7,
    submitted_at: '01-01-2027 10:00',
    changes: [{ label: 'العنوان', before: null, after: 'عنوان جديد' }],
    spouses: [],
    children: [],
    family_changed: false,
};
const martyr = {
    id: 3,
    national_id: '1'.repeat(9),
    id_problem: 'رقم الهوية فيه خطأ',
    link_status: { value: 'pending', label: 'قيد المراجعة' },
    import_note: null,
    sections: [
        {
            title: 'السكن',
            rows: [{ label: 'العنوان', value: null }],
        },
    ],
    spouses: [],
    children: [],
};
const page = (manage = true) =>
    render(
        <ConfirmProvider>
            <MartyrShow
                martyr={martyr}
                pending={pending}
                history={[]}
                can={{ manage }}
            />
        </ConfirmProvider>,
    );

afterEach(() => {
    cleanup();
    post.mockReset();
    resetInertia();
});

describe('a martyr record with a pending update', () => {
    it('shows the stored value beside the sent one and offers no reopening', () => {
        page();

        expect(screen.getAllByText('عنوان جديد').length).toBeGreaterThan(0);
        expect(screen.getByText('لم تتغير بيانات الأسرة.')).toBeTruthy();
        expect(screen.queryByText(/إعادة فتح/)).toBeNull();
    });

    it('warns about a wrong national id', () => {
        page();

        expect(screen.getByText('رقم الهوية فيه خطأ')).toBeTruthy();
    });

    it('hides the edit button while the update waits', () => {
        page();

        expect(screen.queryByRole('link', { name: /تعديل/ })).toBeNull();
    });

    it('says when someone else already decided the update', () => {
        setPageProps({ errors: { update: 'سبق اتخاذ قرار في هذا التحديث.' } });
        page();

        expect(
            screen.getByText('سبق اتخاذ قرار في هذا التحديث.'),
        ).toBeTruthy();
    });

    it('approves only after a confirmation', async () => {
        page();

        fireEvent.click(screen.getByRole('button', { name: 'اعتماد' }));
        expect(post).not.toHaveBeenCalled();
        fireEvent.click(
            await screen.findByRole('button', { name: 'تأكيد الاعتماد' }),
        );

        await waitFor(() =>
            expect(post).toHaveBeenCalledWith(
                '/martyrs/updates/7/approve',
                expect.anything(),
            ),
        );
    });

    it('rejects only with a note', async () => {
        page();

        fireEvent.click(screen.getByRole('button', { name: 'رفض التحديث' }));
        const dialog = await screen.findByRole('dialog');
        const submit = dialog.querySelector(
            'button[type="submit"]',
        ) as HTMLButtonElement;

        expect(submit.disabled).toBe(true);
        fireEvent.change(screen.getByLabelText(/سبب الرفض/), {
            target: { value: 'سبب تجريبي' },
        });
        fireEvent.click(submit);

        expect(post).toHaveBeenCalledWith(
            '/martyrs/updates/7/reject',
            expect.anything(),
        );
    });

    it('offers no decision to a viewer', () => {
        page(false);

        expect(screen.queryByRole('button', { name: 'اعتماد' })).toBeNull();
        expect(screen.queryByRole('link', { name: /تعديل/ })).toBeNull();
    });
});
