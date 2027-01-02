// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { inertia, resetInertia } from '@/test/inertia';
import MartyrsIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));

vi.mock('@/routes/martyrs', () => ({
    index: Object.assign(() => '/martyrs', { url: () => '/martyrs' }),
    create: () => '/martyrs/create',
    show: Object.assign((id: number) => `/martyrs/${id}`, {
        url: (id: number) => `/martyrs/${id}`,
    }),
}));

vi.mock('@/routes/exports', () => ({
    download: { url: () => '/exports/martyrs' },
}));

const props = {
    martyrs: {
        data: [],
        page: 1,
        last_page: 1,
        per_page: 25,
        total: 0,
        from: null,
        to: null,
    },
    filters: {},
    options: {
        governorates: [],
        link_statuses: [
            { value: 'open', label: 'بانتظار التحديث' },
            { value: 'pending', label: 'قيد المراجعة' },
            { value: 'closed', label: 'محدّث' },
            { value: 'rejected', label: 'تحديث مرفوض' },
        ],
    },
    counts: { open: 4, pending: 3, closed: 2, rejected: 1 },
    bad_id_count: 2,
    can: { manage: true, export: true },
    public_url: 'https://public.example/martyrs',
};

beforeEach(resetInertia);
afterEach(cleanup);

describe('the martyr records list', () => {
    it('shows the four counts, the public link and the actions', () => {
        render(<MartyrsIndex {...props} />);

        expect(
            screen.getByRole('button', { name: /تحديث مرفوض/ }).textContent,
        ).toContain('1');
        expect(screen.getByText(props.public_url)).toBeTruthy();
        expect(screen.getByRole('link', { name: /إضافة شهيد/ })).toBeTruthy();
    });

    it('filters by a pressed count', () => {
        render(<MartyrsIndex {...props} />);

        fireEvent.click(screen.getByRole('button', { name: /قيد المراجعة/ }));

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/martyrs',
            expect.objectContaining({ link_status: 'pending' }),
            expect.anything(),
        );
    });

    it('narrows the list to the records with a wrong id', () => {
        render(<MartyrsIndex {...props} />);

        fireEvent.click(
            screen.getByRole('button', { name: /هوية فيها مشكلة/ }),
        );

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/martyrs',
            expect.objectContaining({ bad_id: '1' }),
            expect.anything(),
        );
    });

    it('hides the actions without permission', () => {
        render(
            <MartyrsIndex
                {...props}
                can={{ manage: false, export: false }}
                public_url={null}
            />,
        );

        expect(screen.queryByRole('link', { name: /إضافة شهيد/ })).toBeNull();
        expect(screen.queryByText(/رابط الأسر/)).toBeNull();
    });
});
