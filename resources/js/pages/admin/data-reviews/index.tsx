import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { useState } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { DataTable } from '@/components/data-table';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { dashboard } from '@/routes';
import { index } from '@/routes/admin/data-reviews';
import type { BreadcrumbItem } from '@/types';
import { ResolveDialog } from './resolve-dialog';
import type {
    DataReviewItem,
    PaginationLink,
    ReviewFilters,
    ReviewOptions,
} from './types';

type Props = {
    reviews: { data: DataReviewItem[]; meta: { links: PaginationLink[] } };
    filters: ReviewFilters;
    options: ReviewOptions;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'مراجعة البيانات', href: index() },
];

function Pager({ links }: { links: PaginationLink[] }) {
    const previous = links[0];
    const next = links[links.length - 1];

    if (!previous?.url && !next?.url) {
        return null;
    }

    return (
        <nav className="flex gap-2" aria-label="الصفحات">
            {previous?.url && (
                <Button asChild size="sm" variant="outline">
                    <Link href={previous.url}>
                        <ActionIcon name="back" />
                        السابق
                    </Link>
                </Button>
            )}
            {next?.url && (
                <Button asChild size="sm" variant="outline">
                    <Link href={next.url}>
                        <ActionIcon name="next" />
                        التالي
                    </Link>
                </Button>
            )}
        </nav>
    );
}

export default function DataReviewsIndex({
    reviews,
    filters,
    options,
}: Props) {
    const [selected, setSelected] = useState<DataReviewItem | null>(null);
    const { busy, handlers } = useBusy();

    const apply = (next: ReviewFilters) => {
        const query = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        router.get(
            index.url({ query }),
            {},
            { preserveState: true, ...handlers },
        );
    };

    // «مفتوحة» is the default status, so only another status narrows the list.
    const active = countActiveFilters({
        status: filters.status === 'open' ? null : filters.status,
        type: filters.type,
        field: filters.field,
    });

    const columns: ColumnDef<DataReviewItem>[] = [
        {
            header: 'النوع',
            id: 'type',
            cell: ({ row }) => row.original.type.label,
        },
        {
            header: 'الشخص',
            id: 'person',
            cell: ({ row }) => row.original.person?.name ?? '—',
        },
        {
            header: 'الحقل',
            id: 'field',
            cell: ({ row }) => row.original.field_label ?? '—',
        },
        {
            header: 'الحالية',
            id: 'existing',
            cell: ({ row }) => (
                <span>
                    {row.original.existing_value ?? '—'}
                    {row.original.existing_source && (
                        <Badge variant="secondary" className="ms-2">
                            {row.original.existing_source}
                        </Badge>
                    )}
                </span>
            ),
        },
        {
            header: 'الواردة',
            id: 'incoming',
            cell: ({ row }) => (
                <span>
                    {row.original.incoming_value ?? '—'}
                    {row.original.incoming_source && (
                        <Badge variant="secondary" className="ms-2">
                            {row.original.incoming_source}
                        </Badge>
                    )}
                </span>
            ),
        },
        {
            header: 'الحالة',
            id: 'status',
            cell: ({ row }) => row.original.status.label,
        },
        {
            header: 'إجراء',
            id: 'actions',
            cell: ({ row }) =>
                row.original.status.value === 'open' ? (
                    <Button
                        size="sm"
                        variant="outline"
                        className="max-md:min-h-11"
                        icon={actionIcons.resolveReview}
                        onClick={() => setSelected(row.original)}
                    >
                        حل
                    </Button>
                ) : null,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="مراجعة البيانات" />

            <PageContainer>
                <PageHeader
                    title="مراجعة البيانات"
                    description="بنود أنتجها الدمج وتحتاج قراراً: إبقاء الحالي أو استخدام الوارد أو تعديل يدوي أو تجاهل."
                />

                {filters.person && (
                    <div className="flex flex-wrap items-center gap-3 rounded-md border bg-muted/50 p-3 text-sm">
                        <span>
                            بنود الشخص رقم{' '}
                            <bdi dir="ltr" className="tabular-nums">
                                {filters.person}
                            </bdi>{' '}
                            فقط.
                        </span>
                        <Button
                            size="sm"
                            variant="outline"
                            icon={actionIcons.clearFilters}
                            onClick={() => apply({ ...filters, person: null })}
                        >
                            عرض كل البنود
                        </Button>
                    </div>
                )}

                <FilterBar
                    activeCount={active}
                    onClear={() => apply({ status: 'open', type: null, field: null })}
                >
                    <FilterSelect
                        label="الحالة"
                        value={filters.status}
                        allLabel="الافتراضي (مفتوحة)"
                        options={options.statuses}
                        onChange={(value) =>
                            apply({ ...filters, status: value ?? 'open' })
                        }
                    />
                    <FilterSelect
                        label="النوع"
                        value={filters.type ?? undefined}
                        allLabel="كل الأنواع"
                        options={options.types}
                        onChange={(type) => apply({ ...filters, type })}
                    />
                    <FilterSelect
                        label="الحقل"
                        value={filters.field ?? undefined}
                        allLabel="كل الحقول"
                        options={options.fields}
                        onChange={(field) => apply({ ...filters, field })}
                    />
                </FilterBar>

                <DataTable
                    columns={columns}
                    data={reviews.data}
                    isLoading={busy}
                    emptyTitle="لا توجد بنود مطابقة"
                    emptyAction={
                        active > 0 && (
                            <Button
                                variant="outline"
                                className="min-h-11"
                                icon={actionIcons.clearFilters}
                                onClick={() =>
                                    apply({
                                        status: 'open',
                                        type: null,
                                        field: null,
                                    })
                                }
                            >
                                مسح الفلاتر
                            </Button>
                        )
                    }
                />

                <Pager links={reviews.meta.links} />
            </PageContainer>

            <ResolveDialog
                review={selected}
                resolutions={options.resolutions}
                onClose={() => setSelected(null)}
            />
        </AppLayout>
    );
}
