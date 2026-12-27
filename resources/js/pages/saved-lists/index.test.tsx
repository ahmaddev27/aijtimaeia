// @vitest-environment jsdom
import { cleanup, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { inertia, resetInertia } from '@/test/inertia';
import SavedListsIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/routes/saved-lists', () => ({
    create: () => '/saved-lists/create',
    index: Object.assign(() => '/saved-lists', { url: () => '/saved-lists' }),
    show: { url: (id: number) => `/saved-lists/${id}` },
    preview: {},
    store: {},
}));
vi.mock('@/routes/saved-lists/rows', () => ({
    candidates: {},
    differences: {},
    search: {},
}));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

beforeEach(resetInertia);

afterEach(cleanup);

describe('SavedListsIndex', () => {
    it('asks for the last page when this one is past it', () => {
        render(
            <SavedListsIndex
                lists={{
                    data: [],
                    page: 2,
                    last_page: 1,
                    per_page: 50,
                    total: 50,
                }}
                canManage={false}
            />,
        );

        expect(inertia.router.get).toHaveBeenCalledWith(
            '/saved-lists',
            { page: 1 },
            expect.anything(),
        );
    });
});
