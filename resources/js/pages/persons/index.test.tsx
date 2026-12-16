// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { Results } from '@/lib/persons';
import { resetInertia, setPageProps } from '@/test/inertia';
import PersonsIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/hooks/use-person-search', () => ({
    usePersonSearch: () => ({
        loading: false,
        typed: () => {},
        go: () => {},
    }),
}));
vi.mock('@/components/persons/column-picker', () => ({
    ColumnPicker: () => null,
}));
vi.mock('@/components/persons/mobile-actions', () => ({
    PersonsMobileActions: () => null,
}));
vi.mock('@/components/persons/export-button', () => ({
    ExportButton: () => null,
    useExcelExport: () => ({ error: null }),
}));
vi.mock('@/components/persons/filter-panel', () => ({
    PersonMainFilters: () => null,
    PersonExtraFilters: () => null,
    countExtraFilters: () => 0,
}));

const FOUND: Results = {
    data: [{ id: 1, full_name: 'اسم تجريبي' }],
    total: 1,
    current_page: 1,
    per_page: 25,
    last_page: 1,
    hint: null,
};

const NOTHING: Results = { ...FOUND, data: [], total: 0 };

const MESSAGE = 'عدد الأرقام أكبر من المسموح: اكتب حتى 12 رقماً لرقم الهوية، أو رقم جوال.';

function show(
    searchError: string | null,
    results: Results,
    errors: Record<string, string> = {},
) {
    setPageProps({ errors, auth: { permissions: [] } });

    return render(
        <PersonsIndex
            results={results}
            columns={['full_name']}
            columnOptions={[
                { key: 'full_name', label: 'الاسم', required: true },
            ]}
            sortable={[]}
            lookups={{
                governorates: [],
                sectors: [],
                regions: [],
                orgTasks: [],
            }}
            query="123456789"
            searchError={searchError}
            filters={{}}
            sort="full_name"
            dir="asc"
        />,
    );
}

beforeEach(resetInertia);
afterEach(cleanup);

describe('PersonsIndex search error', () => {
    it('shows the results even when a leftover errors prop is set', () => {
        show(null, FOUND, { q: MESSAGE });

        expect(screen.getAllByText('اسم تجريبي').length).toBeGreaterThan(0);
    });

    it('hides the results and says why when the response carries a searchError', () => {
        show(MESSAGE, NOTHING);

        expect(screen.getByText(MESSAGE)).toBeTruthy();
        expect(screen.queryByText('لا توجد نتائج مطابقة')).toBeNull();
    });
});
