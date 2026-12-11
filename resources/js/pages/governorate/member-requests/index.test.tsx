// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { resetInertia, setPageProps } from '@/test/inertia';
import type { MemberRequestRow, Paged } from './types';
import MemberRequestsIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/components/filter-bar', () => ({
    FilterBar: ({ children }: { children: ReactNode }) => <div>{children}</div>,
    FilterText: () => null,
    FilterSelect: () => null,
    DateRangeFilter: () => null,
}));
vi.mock('@/routes/governorate/member-requests', () => {
    const route = (url: string) => Object.assign(() => url, { url: () => url });
    const show = (id: number) => `/governorate/member-requests/${id}`;

    return {
        index: route('/governorate/member-requests'),
        show: Object.assign(show, { url: show }),
    };
});

afterEach(() => {
    cleanup();
    resetInertia();
});

const row: MemberRequestRow = {
    id: 5,
    full_name: 'اسم تجريبي',
    phone: null,
    family_size: 4,
    status: 'pending',
    status_label: 'قيد المراجعة',
    sent: false,
    created_at: '2026-03-15T09:00:00Z',
};

const paged = (data: MemberRequestRow[]): Paged<MemberRequestRow> => ({
    data,
    page: 1,
    last_page: 1,
    per_page: 20,
    total: data.length,
    from: data.length ? 1 : null,
    to: data.length || null,
});

const renderPage = (data: MemberRequestRow[]) =>
    render(
        <MemberRequestsIndex
            requests={paged(data)}
            filters={{}}
            statuses={[{ value: 'pending', label: 'قيد المراجعة' }]}
            sources={[{ value: 'link', label: 'رابط الطلب' }]}
        />,
    );

describe('MemberRequestsIndex', () => {
    it('lists the requests with a link to each one', () => {
        renderPage([row]);

        const links = screen.getAllByRole('link', { name: 'اسم تجريبي' });

        expect(links.length).toBeGreaterThan(0);
        expect(links[0].getAttribute('href')).toBe(
            '/governorate/member-requests/5',
        );
        expect(screen.getAllByText('قيد المراجعة').length).toBeGreaterThan(0);
    });

    it('shows the empty state when there are no requests', () => {
        renderPage([]);

        expect(screen.getByText('لا توجد طلبات بعد')).toBeTruthy();
    });

    it('shows the refused period as a message', () => {
        setPageProps({
            errors: { date_to: 'تاريخ النهاية قبل تاريخ البداية' },
        });
        renderPage([row]);

        expect(screen.getByRole('alert').textContent).toContain(
            'تاريخ النهاية قبل تاريخ البداية',
        );
    });
});
