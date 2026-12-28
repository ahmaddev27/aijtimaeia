// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { resetInertia, setPageProps } from '@/test/inertia';
import '@/test/dom';
import type { LetterRow, Paged } from './types';
import GovernorateLettersIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/routes/governorate/letters', () => {
    const route = (url: string) => Object.assign(() => url, { url: () => url });
    const show = (id: number) => `/governorate/letters/${id}`;
    const pdf = (id: number) => `/governorate/letters/${id}/pdf`;
    const word = (id: number) => `/governorate/letters/${id}/word`;

    return {
        index: route('/governorate/letters'),
        create: route('/governorate/letters/create'),
        show: Object.assign(show, { url: show }),
        pdf: Object.assign(pdf, { url: pdf }),
        word: Object.assign(word, { url: word }),
    };
});

afterEach(() => {
    cleanup();
    resetInertia();
});

const row: LetterRow = {
    id: 3,
    number: '15/2026',
    letter_date: '2026-03-15',
    governorate: 'محافظة تجريبية',
    account_name: 'حساب تجريبي',
    requests_count: 4,
    created_at: '2026-03-15T09:00:00Z',
};

const paged = (data: LetterRow[]): Paged<LetterRow> => ({
    data,
    page: 1,
    last_page: 1,
    per_page: 20,
    total: data.length,
    from: data.length ? 1 : null,
    to: data.length || null,
});

const renderPage = (data: LetterRow[], permissions: string[] = []) => {
    setPageProps({ auth: { permissions } });

    return render(<GovernorateLettersIndex letters={paged(data)} />);
};

describe('GovernorateLettersIndex', () => {
    it('links each letter to its page', () => {
        renderPage([row]);

        const links = screen.getAllByRole('link', { name: /15\/2026/ });

        expect(links[0].getAttribute('href')).toBe('/governorate/letters/3');
    });

    it('offers a new letter only with the send-letter permission', () => {
        renderPage([row], ['member_requests.send_letter']);

        expect(
            screen
                .getByRole('link', { name: 'كتاب جديد' })
                .getAttribute('href'),
        ).toBe('/governorate/letters/create');
    });

    it('hides the new letter button without the permission', () => {
        renderPage([row]);

        expect(screen.queryByRole('link', { name: 'كتاب جديد' })).toBeNull();
    });

    it('offers the Word file next to every PDF button', () => {
        renderPage([row]);

        const pdfs = screen.getAllByRole('button', { name: 'طباعة PDF' });

        expect(
            screen.getAllByRole('button', { name: 'تحميل Word' }),
        ).toHaveLength(pdfs.length);
    });

    it('shows the empty state when no letter was sent', () => {
        renderPage([]);

        expect(screen.getByText('لا توجد كتب مرسلة بعد')).toBeTruthy();
    });
});
