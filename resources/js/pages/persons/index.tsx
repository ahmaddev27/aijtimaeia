import { Head, Link, router, usePage } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterField } from '@/components/filter-bar';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { ColumnPicker } from '@/components/persons/column-picker';
import {
    ExportButton,
    useExcelExport,
} from '@/components/persons/export-button';
import {
    countExtraFilters,
    PersonExtraFilters,
    PersonMainFilters,
    PersonShortcuts,
} from '@/components/persons/filter-panel';
import { PersonsMobileActions } from '@/components/persons/mobile-actions';
import { PaginationBar } from '@/components/persons/pagination-bar';
import { PersonCards } from '@/components/persons/person-cards';
import { ResultsTable } from '@/components/persons/results-table';
import { CardSkeleton, TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePersonSearch } from '@/hooks/use-person-search';
import { useSyncedState } from '@/hooks/use-synced-state';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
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
import type { PageErrors } from '@/types/ui';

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
    const { errors, auth } = usePage<{ errors: PageErrors; auth: Auth }>()
        .props;
    const permissions = auth.permissions;
    const canExport = permissions.includes('persons.export');
    const canCreate = permissions.includes('persons.create');
    const canFilterByCaseStudy = permissions.includes('case_studies.view');
    const [text, setText] = useSyncedState(props.query);
    const current: SearchState = {
        q: props.query,
        filters: props.filters,
        sort: props.sort,
        dir: props.dir,
        page: results.current_page,
        perPage: results.per_page,
    };
    const { loading, typed, go } = usePersonSearch();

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
    const exporter = useExcelExport(exportParams(current));
    const exportDisabled = !hasCriteria || results.total === 0;
    const onFilter = (key: string, value: FilterValue | null) =>
        change({ filters: withFilter(props.filters, key, value) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="الاستعلام" />
            <PageContainer>
                <PageHeader
                    title="الاستعلام"
                    description="البحث في أفراد الهيكل بالاسم أو الهوية أو الجوال، مع فلاتر المحافظة والقاطع والمنطقة والمهام."
                    actions={
                        <>
                            {canCreate && (
                                <Button asChild className="min-h-11">
                                    <Link href={create()}>
                                        <ActionIcon name="addPerson" />
                                        إضافة شخص
                                    </Link>
                                </Button>
                            )}
                            <div className="hidden items-center gap-2 md:flex">
                                <ColumnPicker
                                    options={columnOptions}
                                    visible={columns}
                                    onChange={saveVisibleColumns}
                                />
                                {canExport && (
                                    <ExportButton
                                        exporter={exporter}
                                        disabled={exportDisabled}
                                    />
                                )}
                            </div>
                            <div className="md:hidden">
                                <PersonsMobileActions
                                    options={columnOptions}
                                    visible={columns}
                                    onColumns={saveVisibleColumns}
                                    exporter={canExport ? exporter : null}
                                    exportDisabled={exportDisabled}
                                />
                            </div>
                        </>
                    }
                />
                {canExport && !hasCriteria && (
                    <p className="text-sm text-muted-foreground">
                        ابحث أو اختر فلتراً أولاً لتفعيل التصدير.
                    </p>
                )}
                {exporter.error && (
                    <p role="alert" className="text-sm text-destructive">
                        {exporter.error}
                    </p>
                )}

                <FilterBar
                    activeCount={countActiveFilters(props.filters)}
                    extraActiveCount={countExtraFilters(props.filters)}
                    onClear={() => change({ filters: {} })}
                    chips={
                        <PersonShortcuts
                            filters={props.filters}
                            onChange={onFilter}
                        />
                    }
                    extra={
                        <PersonExtraFilters
                            lookups={lookups}
                            filters={props.filters}
                            onChange={onFilter}
                            canFilterByCaseStudy={canFilterByCaseStudy}
                        />
                    }
                    search={
                        <FilterField label="بحث" htmlFor="person-search">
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
                        </FilterField>
                    }
                >
                    <PersonMainFilters
                        lookups={lookups}
                        filters={props.filters}
                        onChange={onFilter}
                    />
                </FilterBar>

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
                            <TableSkeleton
                                rows={Math.min(results.per_page, 20)}
                                columns={columns.length}
                            />
                        </div>
                        <div className="md:hidden">
                            <CardSkeleton count={4} />
                        </div>
                    </>
                ) : results.data.length === 0 ? (
                    <EmptyState
                        kind={hasCriteria ? 'filtered' : 'none'}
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
                                    icon={actionIcons.clearFilters}
                                    onClick={() => change({ filters: {} })}
                                >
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
