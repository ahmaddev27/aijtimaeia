// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import { resetInertia, setPageProps } from '@/test/inertia';
import '@/test/dom';
import ExternalCaseBatchCreate from './create';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (key: keyof T, value: T[keyof T]) =>
                    setData({ ...data, [key]: value }),
                transform: vi.fn(),
                errors: {},
                processing: false,
                post,
            };
        },
    };
});
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/routes', () => ({ dashboard: () => '/' }));
vi.mock('@/routes/external-case-batches', () => {
    const route = (url: string) => Object.assign(() => url, { url: () => url });

    return {
        create: route('/external-case-batches/create'),
        index: route('/external-case-batches'),
        store: route('/external-case-batches'),
    };
});

const paging = {
    page: 1,
    last_page: 1,
    per_page: 25,
    total: 1,
    from: 1,
    to: 1,
};
const candidates = {
    ...paging,
    governorate_id: 3,
    data: [
        {
            id: 5,
            number: '12/2026',
            person_name: 'اسم تجريبي',
            family_size: 4,
            amount_text: '100 شيكل',
            letter_date: '2026-12-01',
        },
    ],
};

const flush = () => act(async () => {});

async function submitWithOneChosen() {
    render(
        <ConfirmProvider>
            <ExternalCaseBatchCreate
                candidates={candidates}
                governorates={[]}
            />
        </ConfirmProvider>,
    );
    fireEvent.click(screen.getAllByRole('checkbox', { name: 'تحديد 12/2026' })[0]);
    fireEvent.click(screen.getByRole('button', { name: /إنشاء الكشف/ }));
    await flush();
}

describe('batch creation confirmation', () => {
    beforeEach(() => {
        resetInertia();
        post.mockReset();
    });
    afterEach(cleanup);

    it('asks first, stating the count and that the number is not reusable, and sends nothing on cancel', async () => {
        await submitWithOneChosen();

        const dialog = screen.getByRole('alertdialog');
        expect(dialog.textContent).toContain('1 حالة');
        expect(dialog.textContent).toContain('لا يمكن إعادة استخدامه');

        fireEvent.click(within(dialog).getByRole('button', { name: 'إلغاء' }));
        await flush();

        expect(post).not.toHaveBeenCalled();
    });

    it('posts once after the user confirms', async () => {
        await submitWithOneChosen();

        fireEvent.click(
            within(screen.getByRole('alertdialog')).getByRole('button', {
                name: 'إنشاء الكشف',
            }),
        );
        await flush();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post).toHaveBeenCalledWith('/external-case-batches');
    });
});

describe('refused governorate choice', () => {
    beforeEach(resetInertia);
    afterEach(cleanup);

    it('shows the page error as an alert above the neutral prompt', () => {
        setPageProps({
            errors: { governorate_id: 'المحافظة المختارة غير صالحة.' },
        });
        render(
            <ConfirmProvider>
                <ExternalCaseBatchCreate
                    candidates={{ ...candidates, governorate_id: null, data: [] }}
                    governorates={[{ id: 1, name: 'محافظة أ' }]}
                />
            </ConfirmProvider>,
        );

        expect(screen.getByRole('alert').textContent).toContain(
            'المحافظة المختارة غير صالحة.',
        );
        expect(
            screen.getByText('اختر المحافظة لعرض طلباتها المعتمدة'),
        ).toBeTruthy();
    });

    it('shows no alert when nothing was refused', () => {
        render(
            <ConfirmProvider>
                <ExternalCaseBatchCreate
                    candidates={candidates}
                    governorates={[]}
                />
            </ConfirmProvider>,
        );

        expect(screen.queryByRole('alert')).toBeNull();
    });
});
