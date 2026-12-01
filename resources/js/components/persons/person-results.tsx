import { EmptyState } from '@/components/empty-state';
import { PersonCards } from '@/components/persons/person-cards';
import { ResultsTable } from '@/components/persons/results-table';
import { CardSkeleton, TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { ColumnOption, Results } from '@/lib/persons';

type Props = {
    loading: boolean;
    /** The server refused the query: the previous results no longer match it, so none are shown (not while loading). */
    rejected: boolean;
    results: Results;
    columns: string[];
    columnOptions: ColumnOption[];
    sortable: string[];
    sort: string;
    dir: 'asc' | 'desc';
    hasCriteria: boolean;
    activeFilters: number;
    onSort: (column: string) => void;
    onClearFilters: () => void;
};

/** The skeleton, the empty state or the results (table on desktop, cards on mobile) of the person search. */
export function PersonResults(props: Props) {
    const { loading, rejected, results, columns, hasCriteria } = props;

    if (loading) {
        return (
            <>
                <div className="hidden md:block">
                    <TableSkeleton
                        rows={Math.min(results.per_page, 20)}
                        columns={columns.length}
                    />
                </div>
                <div className="md:hidden">
                    <CardSkeleton count={4} />
                </div>
            </>
        );
    }

    // The refused query's error stays until the next visit ends, so a loading retry must show its skeleton first.
    if (rejected) {
        return null;
    }

    if (results.data.length === 0) {
        return (
            <EmptyState
                kind={hasCriteria ? 'filtered' : 'none'}
                title={hasCriteria ? 'لا توجد نتائج مطابقة' : 'ابدأ بالبحث'}
                description={
                    hasCriteria
                        ? 'جرّب تعديل نص البحث أو الفلاتر.'
                        : 'اكتب اسماً أو رقم هوية أو جوال، أو اختر فلتراً.'
                }
                action={
                    props.activeFilters > 0 && (
                        <Button
                            variant="outline"
                            className="min-h-11"
                            icon={actionIcons.clearFilters}
                            onClick={props.onClearFilters}
                        >
                            مسح الفلاتر
                        </Button>
                    )
                }
            />
        );
    }

    return (
        <>
            <ResultsTable
                rows={results.data}
                columns={columns}
                options={props.columnOptions}
                sortable={props.sortable}
                sort={props.sort}
                dir={props.dir}
                onSort={props.onSort}
            />
            <PersonCards rows={results.data} columns={columns} />
        </>
    );
}
