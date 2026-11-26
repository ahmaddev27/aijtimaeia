import { Head, router } from '@inertiajs/react';
import { PendingExport } from '@/components/disbursements/pending-export';
import { PendingFilterBar } from '@/components/disbursements/pending-filters';
import {
    PendingCards,
    PendingTable,
} from '@/components/disbursements/pending-rows';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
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

export default function PendingList({ cases, filters, options, canExport }: Props) {
    const go = (query: Record<string, string | number | undefined>) =>
        router.get(pending.url({ query: cleanQuery(query) }), {}, { preserveState: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="قيد الانتظار" />

            <div className="space-y-6 p-4">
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

                {cases.data.length === 0 ? (
                    <EmptyState title="لا توجد دراسات قيد الانتظار" />
                ) : (
                    <>
                        <PendingTable rows={cases.data} />
                        <PendingCards rows={cases.data} />
                    </>
                )}

                <nav
                    aria-label="الترقيم"
                    className="flex flex-wrap items-center justify-between gap-3"
                >
                    <p className="text-sm text-muted-foreground">
                        عدد الدراسات: {cases.total}
                    </p>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            className="min-h-11"
                            icon={actionIcons.back}
                            disabled={cases.current_page <= 1}
                            onClick={() => go({ ...filters, page: cases.current_page - 1 })}
                        >
                            السابق
                        </Button>
                        <span className="text-sm">
                            {cases.current_page} / {cases.last_page}
                        </span>
                        <Button
                            variant="outline"
                            className="min-h-11"
                            icon={actionIcons.next}
                            disabled={cases.current_page >= cases.last_page}
                            onClick={() => go({ ...filters, page: cases.current_page + 1 })}
                        >
                            التالي
                        </Button>
                    </div>
                </nav>
            </div>
        </AppLayout>
    );
}
