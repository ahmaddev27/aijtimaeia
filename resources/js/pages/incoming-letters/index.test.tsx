// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { IncomingLetterRow, Paged } from './types';
import IncomingLettersIndex from './index';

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
vi.mock('@/routes/incoming-letters', () => {
    const route = (url: string) => Object.assign(() => url, { url: () => url });
    const show = (id: number) => `/incoming-letters/${id}`;

    return {
        index: route('/incoming-letters'),
        show: Object.assign(show, { url: show }),
    };
});

afterEach(cleanup);

const row: IncomingLetterRow = {
    id: 9,
    number: '21/2026',
    letter_date: '2026-03-15',
    governorate: 'محافظة تجريبية',
    account_name: 'حساب تجريبي',
    requests_count: 2,
    created_at: '2026-03-15T09:00:00Z',
    status: 'new',
    status_label: 'جديد',
};

const paged = (data: IncomingLetterRow[]): Paged<IncomingLetterRow> => ({
    data,
    page: 1,
    last_page: 1,
    per_page: 20,
    total: data.length,
    from: data.length ? 1 : null,
    to: data.length || null,
});

const renderPage = (data: IncomingLetterRow[]) =>
    render(
        <IncomingLettersIndex
            letters={paged(data)}
            filters={{}}
            statuses={[{ value: 'new', label: 'جديد' }]}
            governorates={[{ id: 1, name: 'محافظة تجريبية' }]}
        />,
    );

describe('IncomingLettersIndex', () => {
    it('lists the letters with a status badge and a link to each one', () => {
        renderPage([row]);

        const links = screen.getAllByRole('link', { name: /21\/2026/ });

        expect(links[0].getAttribute('href')).toBe('/incoming-letters/9');
        expect(
            document.querySelector('[data-status="new"]')?.textContent,
        ).toBe('جديد');
    });

    it('shows the empty state when no letter arrived', () => {
        renderPage([]);

        expect(screen.getByText('لا توجد كتب واردة بعد')).toBeTruthy();
    });
});
