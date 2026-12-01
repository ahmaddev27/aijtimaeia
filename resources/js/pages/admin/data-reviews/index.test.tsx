// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import DataReviewsIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const OPTIONS = { statuses: [], types: [], resolutions: [], fields: [] };

describe('DataReviewsIndex export', () => {
    it('downloads the export with the current filters', () => {
        const fetchSpy = vi.fn().mockResolvedValue({
            ok: false,
            status: 429,
            redirected: false,
            headers: new Headers(),
        });
        vi.stubGlobal('fetch', fetchSpy);

        render(
            <DataReviewsIndex
                reviews={{ data: [], meta: { links: [] } }}
                filters={{
                    status: 'open',
                    type: 'phone_conflict',
                    field: null,
                }}
                options={OPTIONS}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'تصدير Excel' }));

        const url = String(fetchSpy.mock.calls[0][0]);

        expect(url).toContain('/admin/data-reviews/export');
        expect(url).toContain('status=open');
        expect(url).toContain('type=phone_conflict');
        expect(url).not.toContain('field=');
    });

    it('passes the person filter to the export', () => {
        const fetchSpy = vi.fn().mockResolvedValue({
            ok: false,
            status: 429,
            redirected: false,
            headers: new Headers(),
        });
        vi.stubGlobal('fetch', fetchSpy);

        render(
            <DataReviewsIndex
                reviews={{ data: [], meta: { links: [] } }}
                filters={{
                    status: 'open',
                    type: null,
                    field: null,
                    person: 7,
                }}
                options={OPTIONS}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'تصدير Excel' }));

        expect(String(fetchSpy.mock.calls[0][0])).toContain('person=7');
    });
});
