import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import { ExportGroup } from '@/components/export-group';
import { DateRangeFilter, FilterBar } from '@/components/filter-bar';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { countActiveFilters } from '@/lib/filters';
import { index } from '@/routes/budgets';
import { show } from '@/routes/budgets/governorates';
import { download } from '@/routes/exports';
import type { BreadcrumbItem } from '@/types';
import { BudgetFigures } from './budget-figures';
import type { BudgetReport } from './types';

type Filters = { from?: string; to?: string };

type Props = {
    report: BudgetReport;
    governorates: { id: number; name: string }[];
    filters: Filters;
    canExport: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'موازنات المحافظات', href: index() },
];

function ExportButtons({ filters }: { filters: Filters }) {
    const link = (format: 'xlsx' | 'pdf') =>
        download.url(
            { type: 'budget_report' },
            { query: { ...filters, format } },
        );

    return (
        <ExportGroup>
            <DownloadButton
                variant="outline"
                icon={actionIcons.exportExcel}
                href={link('xlsx')}
            >
                تصدير Excel
            </DownloadButton>
            <DownloadButton
                variant="outline"
                icon={actionIcons.downloadPdf}
                href={link('pdf')}
            >
                تصدير PDF
            </DownloadButton>
        </ExportGroup>
    );
}

function PeriodFilter({ filters }: { filters: Filters }) {
    const { busy, handlers } = useBusy();
    const [draft, setDraft] = useState<Filters>(filters);

    const go = (query: Filters) =>
        router.get(index.url(), query, { preserveState: true, ...handlers });

    const apply = () =>
        go(
            Object.fromEntries(
                Object.entries(draft).filter(([, value]) => value),
            ),
        );

    const clear = () => {
        setDraft({});
        go({});
    };

    return (
        <FilterBar
            activeCount={countActiveFilters(filters)}
            onClear={clear}
            onApply={apply}
            applying={busy}
        >
            <DateRangeFilter
                from={draft.from}
                to={draft.to}
                onChange={({ from, to }) => setDraft({ from, to })}
            />
        </FilterBar>
    );
}

function GovernorateLinks({
    governorates,
}: {
    governorates: Props['governorates'];
}) {
    return (
        <section aria-label="سجل المحافظة" className="space-y-2">
            <h2 className="text-base font-bold">سجل حركات محافظة</h2>
            <ul className="flex flex-wrap gap-2">
                {governorates.map((governorate) => (
                    <li key={governorate.id}>
                        <Link
                            href={show.url({ governorate: governorate.id })}
                            className="inline-flex min-h-11 items-center rounded-md border px-3 text-sm hover:bg-muted"
                        >
                            {governorate.name}
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function BudgetsIndex({
    report,
    governorates,
    filters,
    canExport,
}: Props) {
    const period = Boolean(filters.from || filters.to);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="موازنات المحافظات" />
            <PageContainer>
                <PageHeader
                    title="موازنات المحافظات"
                    description={
                        period
                            ? 'المخصص والمصروف ضمن الفترة المحددة، كل عملة على حدة.'
                            : 'المخصص والمصروف التراكمي حتى اليوم، كل عملة على حدة. المصروف يُحسب من الكتب المصروفة.'
                    }
                    actions={
                        canExport ? <ExportButtons filters={filters} /> : null
                    }
                />
                <PeriodFilter filters={filters} />
                {report.rows.length === 0 ? (
                    <EmptyState
                        kind={period ? 'filtered' : 'none'}
                        title="لا توجد موازنات"
                    />
                ) : (
                    <BudgetFigures rows={report.rows} totals={report.totals} />
                )}
                <GovernorateLinks governorates={governorates} />
            </PageContainer>
        </AppLayout>
    );
}
