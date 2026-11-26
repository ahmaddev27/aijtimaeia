import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus, SlidersHorizontal, X } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { ColumnPicker } from '@/components/persons/column-picker';
import { ExportButton } from '@/components/persons/export-button';
import { FilterPanel } from '@/components/persons/filter-panel';
import { PaginationBar } from '@/components/persons/pagination-bar';
import { PersonCards } from '@/components/persons/person-cards';
import { ResultsTable } from '@/components/persons/results-table';
import { CardSkeleton, TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usePersonSearch } from '@/hooks/use-person-search';
import AppLayout from '@/layouts/app-layout';
import { countActiveFilters } from '@/lib/filters';
import type {
    ColumnOption,
    FilterValue,
    Lookups,
    Results,
    SearchState,
} from '@/lib/persons';
import { exportParams, nextSort, withFilter, withReset } from '@/lib/persons';
import { create, index } from '@/routes/persons';
import { update as saveColumns } from '@/routes/persons/columns';
import type { Auth, BreadcrumbItem } from '@/types';

type Props = {
    results: Results;
    columns: string[];
    columnOptions: ColumnOption[];
    sortable: string[];
    lookups: Lookups;
    query: string;
    filters: Record<string, FilterValue>;
    sort: string;
    dir: 'asc' | 'desc';
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'الاستعلام', href: index() }];

export default function PersonsIndex(props: Props) {
    const { results, columns, columnOptions, sortable, lookups } = props;
    const page = usePage();
    const errors = page.props.errors as Record<string, string>;
    const permissions = (page.props.auth as Auth).permissions;
    const canExport = permissions.includes('persons.export');
    const canCreate = permissions.includes('persons.create');
    const canFilterByCaseStudy = permissions.includes('case_studies.view');
    const [text, setText] = useState(props.query);
    const [showFilters, setShowFilters] = useState(
        Object.keys(props.filters).length > 0,
    );
    const current: SearchState = {
        q: props.query,
        filters: props.filters,
        sort: props.sort,
        dir: props.dir,
        page: results.current_page,
        perPage: results.per_page,
    };
    const { loading, typed, go } = usePersonSearch(current);

    const change = (patch: Partial<SearchState>) =>
        go(withReset({ ...current, q: text }, patch));

    const onType = (value: string) => {
        setText(value);
        typed(withReset(current, { q: value }));
    };

    const saveVisibleColumns = (next: string[]) =>
        router.put(
            saveColumns.url(),
            { columns: next },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['columns', 'results'],
            },
        );

    const hasCriteria =
        props.query !== '' || Object.keys(props.filters).length > 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الاستعلام" />
            <PageContainer>
                <PageHeader
                    title="الاستعلام"
                    description="البحث في سجل الأشخاص بالاسم أو الهوية أو الجوال، مع فلاتر الهيكل والمهام."
                    actions={
                        <>
                            {canCreate && (
                                <Button asChild className="min-h-11">
                                    <Link href={create()}>
                                        <Plus aria-hidden />
                                        إضافة شخص
                                    </Link>
                                </Button>
                            )}
                            <ColumnPicker
                                options={columnOptions}
                                visible={columns}
                                onChange={saveVisibleColumns}
                            />
                            {canExport && (
                                <ExportButton
                                    params={exportParams(current)}
                                    disabled={
                                        !hasCriteria || results.total === 0
                                    }
                                />
                            )}
                        </>
                    }
                />

                <div className="flex flex-wrap gap-2">
                    <div className="grid min-w-0 flex-1 basis-60 gap-1.5">
                        <Label
                            htmlFor="person-search"
                            className="text-muted-foreground"
                        >
                            بحث
                        </Label>
                        <Input
                            id="person-search"
                            aria-label="بحث"
                            value={text}
                            onChange={(event) => onType(event.target.value)}
                            placeholder="ابحث بالاسم أو الهوية أو الجوال"
                            inputMode="search"
                            maxLength={100}
                            className="min-h-11"
                        />
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 self-end"
                        aria-expanded={showFilters}
                        onClick={() => setShowFilters((open) => !open)}
                    >
                        <SlidersHorizontal aria-hidden />
                        <span className="tabular-nums">
                            الفلاتر ({countActiveFilters(props.filters)})
                        </span>
                    </Button>
                </div>

                {showFilters && (
                    <FilterPanel
                        lookups={lookups}
                        filters={props.filters}
                        onChange={(key, value) =>
                            change({
                                filters: withFilter(props.filters, key, value),
                            })
                        }
                        onClear={() => change({ filters: {} })}
                        canFilterByCaseStudy={canFilterByCaseStudy}
                    />
                )}

                {Object.values(errors).map((message) => (
                    <p key={message} className="text-sm text-destructive">
                        {message}
                    </p>
                ))}
                {results.hint && (
                    <p className="text-sm text-muted-foreground">
                        {results.hint}
                    </p>
                )}

                {loading ? (
                    <>
                        <div className="hidden md:block">
                            <TableSkeleton rows={8} columns={columns.length} />
                        </div>
                        <div className="md:hidden">
                            <CardSkeleton count={4} />
                        </div>
                    </>
                ) : results.data.length === 0 ? (
                    <EmptyState
                        title={
                            hasCriteria ? 'لا توجد نتائج مطابقة' : 'ابدأ بالبحث'
                        }
                        description={
                            hasCriteria
                                ? 'جرّب تعديل نص البحث أو الفلاتر.'
                                : 'اكتب اسماً أو رقم هوية أو جوال، أو اختر فلتراً.'
                        }
                        action={
                            countActiveFilters(props.filters) > 0 && (
                                <Button
                                    variant="outline"
                                    className="min-h-11"
                                    onClick={() => change({ filters: {} })}
                                >
                                    <X aria-hidden />
                                    مسح الفلاتر
                                </Button>
                            )
                        }
                    />
                ) : (
                    <>
                        <ResultsTable
                            rows={results.data}
                            columns={columns}
                            options={columnOptions}
                            sortable={sortable}
                            sort={props.sort}
                            dir={props.dir}
                            onSort={(column) => change(nextSort(props, column))}
                        />
                        <PersonCards rows={results.data} columns={columns} />
                    </>
                )}

                {results.total > 0 && (
                    <PaginationBar
                        results={results}
                        onPage={(page) => change({ page })}
                        onPerPage={(perPage) => change({ perPage })}
                    />
                )}
            </PageContainer>
        </AppLayout>
    );
}
