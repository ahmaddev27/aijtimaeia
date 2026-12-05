// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import DataCopyIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/routes', () => ({ dashboard: () => '/dashboard' }));
vi.mock('@/routes/admin/data-copy', () => {
    const route = (url: string) =>
        Object.assign(() => ({ url, method: 'get' }), { url: () => url });

    return {
        index: route('/admin/data-copy'),
        excel: route('/admin/data-copy/excel'),
        sql: route('/admin/data-copy/sql'),
    };
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('DataCopyIndex', () => {
    it('warns that the files hold real personal data', () => {
        render(<DataCopyIndex />);

        expect(screen.getByText('بيانات شخصية حقيقية')).toBeTruthy();
        expect(screen.getByText(/احفظهما في مكان آمن/)).toBeTruthy();
    });

    it('opens the Excel download and shows the loading state on that button only', () => {
        const open = vi.fn();
        vi.stubGlobal('open', open);
        render(<DataCopyIndex />);

        const excel = screen.getByRole('button', { name: 'تنزيل Excel' });
        const sql = screen.getByRole('button', { name: 'تنزيل SQL' });
        fireEvent.click(excel);

        expect(open).toHaveBeenCalledWith(
            '/admin/data-copy/excel',
            '_blank',
            'noopener',
        );
        expect(excel.getAttribute('aria-busy')).toBe('true');
        expect(sql.getAttribute('aria-busy')).toBeNull();
    });

    it('opens the SQL download from its own button', () => {
        const open = vi.fn();
        vi.stubGlobal('open', open);
        render(<DataCopyIndex />);

        fireEvent.click(screen.getByRole('button', { name: 'تنزيل SQL' }));

        expect(open).toHaveBeenCalledWith(
            '/admin/data-copy/sql',
            '_blank',
            'noopener',
        );
    });
});
