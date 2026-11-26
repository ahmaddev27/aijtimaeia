import { Head, router } from '@inertiajs/react';
import { PendingExport } from '@/components/disbursements/pending-export';
import { PendingFilterBar } from '@/components/disbursements/pending-filters';
import {
    PendingCards,
    PendingTable,
} from '@/components/disbursements/pending-rows';
import { EmptyState } from '@/components/empty-state';
import { ListPager } from '@/components/list-pager';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Button } from '@/components/ui/button';
import { useBusy } from '@/hooks/use-busy';
import { useLastPageRedirect } from '@/hooks/use-last-page-redirect';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import type {
    PendingFilters,
    PendingOptions,
    PendingPage,
} from '@/lib/pending';
import { cleanQuery } from '@/lib/pending';
import { dashboard } from '@/routes';
import { pending } from '@/routes/disbursements';
import type { BreadcrumbItem } from '@/types';

type Props = {
    cases: PendingPage;
    filters: PendingFilters;
    options: PendingOptions;
    canExport: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'قيد الانتظار', href: pending() },
];

export default function PendingList({
    cases,
    filters,
    options,
    canExport,
}: Props) {
    const { busy, handlers } = useBusy();
    const go = (
        query: Record<string, string | number | undefined>,
        replace = false,
    ) =>
        router.get(
            pending.url({ query: cleanQuery(query) }),
            {},
            { preserveState: true, replace, ...handlers },
        );

    useLastPageRedirect(
        cases.current_page,
        cases.last_page,
        cases.total,
        (page) => go({ ...filters, page }, true),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="قيد الانتظار" />

            <PageContainer>
                <PageHeader
                    title="قيد الانتظار"
                    description="الدراسات التي تنتظر القرار، الأقدم أولاً."
                    actions={
                        canExport && (
                            <PendingExport
                                filters={cleanQuery({ ...filters })}
                                disabled={cases.total === 0}
                            />
                        )
                    }
                />

                <PendingFilterBar
                    filters={filters}
                    options={options}
                    onChange={(next) => go({ ...next })}
                />

                {busy ? (
                    <TableSkeleton
                        rows={Math.min(cases.per_page, 20)}
                        columns={6}
                    />
                ) : cases.data.length === 0 ? (
                    <EmptyState
                        kind={
                            Object.keys(cleanQuery({ ...filters })).length > 0
                                ? 'filtered'
                                : 'none'
                        }
                        title="لا توجد دراسات قيد الانتظار"
                        action={
                            Object.keys(cleanQuery({ ...filters })).length >
                                0 && (
                                <Button
                                    variant="outline"
                                    className="min-h-11"
                                    icon={actionIcons.clearFilters}
                                    onClick={() => go({})}
                                >
                                    مسح الفلاتر
                                </Button>
                            )
                        }
                    />
                ) : (
                    <>
                        <PendingTable rows={cases.data} />
                        <PendingCards rows={cases.data} />
                    </>
                )}

                <ListPager
                    noun="الدراسات"
                    total={cases.total}
                    page={cases.current_page}
                    lastPage={cases.last_page}
                    onPage={(page) => go({ ...filters, page })}
                />
            </PageContainer>
        </AppLayout>
    );
}
