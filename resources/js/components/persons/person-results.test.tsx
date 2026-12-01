// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { PersonResults } from '@/components/persons/person-results';
import type { Results } from '@/lib/persons';
import '@/test/dom';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

afterEach(cleanup);

const RESULTS: Results = {
    data: [{ id: 1, full_name: 'اسم تجريبي' }],
    total: 1,
    current_page: 1,
    per_page: 20,
    last_page: 1,
    hint: null,
};

function show(rejected: boolean) {
    return (
        <PersonResults
            loading={false}
            rejected={rejected}
            results={RESULTS}
            columns={['full_name']}
            columnOptions={[
                { key: 'full_name', label: 'الاسم', required: true },
            ]}
            sortable={[]}
            sort="full_name"
            dir="asc"
            hasCriteria
            activeFilters={0}
            onSort={() => {}}
            onClearFilters={() => {}}
        />
    );
}

describe('PersonResults', () => {
    it('shows the results of an accepted query', () => {
        render(show(false));

        expect(screen.getAllByText('اسم تجريبي').length).toBeGreaterThan(0);
    });

    it('drops the previous results once the query is rejected', () => {
        const { rerender } = render(show(false));

        rerender(show(true));

        expect(screen.queryByText('اسم تجريبي')).toBeNull();
        expect(screen.queryByText('لا توجد نتائج مطابقة')).toBeNull();
    });
});
