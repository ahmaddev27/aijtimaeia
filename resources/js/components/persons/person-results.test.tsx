// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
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

type Overrides = {
    rejected?: boolean;
    loading?: boolean;
    results?: Results;
    hasCriteria?: boolean;
    activeFilters?: number;
    onClearFilters?: () => void;
};

function show({
    rejected = false,
    loading = false,
    results = RESULTS,
    hasCriteria = true,
    activeFilters = 0,
    onClearFilters = () => {},
}: Overrides = {}) {
    return (
        <PersonResults
            loading={loading}
            rejected={rejected}
            results={results}
            columns={['full_name']}
            columnOptions={[
                { key: 'full_name', label: 'الاسم', required: true },
            ]}
            sortable={[]}
            sort="full_name"
            dir="asc"
            hasCriteria={hasCriteria}
            activeFilters={activeFilters}
            onSort={() => {}}
            onClearFilters={onClearFilters}
        />
    );
}

describe('PersonResults', () => {
    it('shows the results of an accepted query', () => {
        render(show());

        expect(screen.getAllByText('اسم تجريبي').length).toBeGreaterThan(0);
    });

    it('shows the other spellings under the name, in the table and in the cards', () => {
        render(
            show({
                results: {
                    ...RESULTS,
                    data: [
                        {
                            id: 1,
                            full_name: 'اسم تجريبي',
                            other_names: ['اسم آخر في ملف'],
                        },
                    ],
                },
            }),
        );

        expect(
            screen.getAllByText('ورد أيضاً باسم: اسم آخر في ملف'),
        ).toHaveLength(2);
    });

    it('shows the task, with the council membership, in the table and in the cards', () => {
        const task = 'مهمة تجريبية، عضو مجلس تنظيمي';

        render(
            <PersonResults
                loading={false}
                rejected={false}
                results={{
                    ...RESULTS,
                    data: [
                        { id: 1, full_name: 'اسم تجريبي', org_task: task },
                    ],
                }}
                columns={['full_name', 'org_task']}
                columnOptions={[
                    { key: 'full_name', label: 'الاسم', required: true },
                    { key: 'org_task', label: 'المهمة', required: false },
                ]}
                sortable={[]}
                sort="full_name"
                dir="asc"
                hasCriteria
                activeFilters={0}
                onSort={() => {}}
                onClearFilters={() => {}}
            />,
        );

        expect(screen.getAllByText(task)).toHaveLength(2);
    });

    it('drops the previous results once the query is rejected', () => {
        const { rerender } = render(show());

        rerender(show({ rejected: true }));

        expect(screen.queryByText('اسم تجريبي')).toBeNull();
        expect(screen.queryByText('لا توجد نتائج مطابقة')).toBeNull();
    });

    it('shows the skeleton while loading a rejected query', () => {
        render(show({ rejected: true, loading: true }));

        expect(screen.getAllByRole('status').length).toBeGreaterThan(0);
        expect(screen.queryByText('اسم تجريبي')).toBeNull();
    });

    it('invites a search when there are no criteria and no results', () => {
        render(
            show({
                results: { ...RESULTS, data: [], total: 0 },
                hasCriteria: false,
            }),
        );

        expect(screen.getByText('ابدأ بالبحث')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'مسح الفلاتر' })).toBeNull();
    });

    it('says nothing matched when criteria give no results', () => {
        render(show({ results: { ...RESULTS, data: [], total: 0 } }));

        expect(screen.getByText('لا توجد نتائج مطابقة')).toBeTruthy();
    });

    it('offers to clear the filters of an empty filtered result', () => {
        const onClear = vi.fn();

        render(
            show({
                results: { ...RESULTS, data: [], total: 0 },
                activeFilters: 2,
                onClearFilters: onClear,
            }),
        );
        fireEvent.click(screen.getByRole('button', { name: 'مسح الفلاتر' }));

        expect(onClear).toHaveBeenCalledTimes(1);
    });
});
