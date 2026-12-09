import { Head, Link, router } from '@inertiajs/react';
import { ActionIcon } from '@/components/action-icon';
import { DownloadButton } from '@/components/download-button';
import { EmptyState } from '@/components/empty-state';
import { ExportGroup } from '@/components/export-group';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { index } from '@/routes/budgets';
import { index as fundsIndex } from '@/routes/budgets/funds';
import { edit as monthlyEdit } from '@/routes/budgets/monthly';
import { download } from '@/routes/exports';
import type { BreadcrumbItem } from '@/types';
import { PeriodSelect } from './period-select';
import type { PeriodQuery } from './period-select';
import { reportTitle } from './report-style';
import { ReportTable } from './report-table';
import type { BudgetPeriod, BudgetReport, PeriodOptions } from './types';

type Props = {
    report: BudgetReport;
    period: BudgetPeriod;
    options: PeriodOptions;
    canExport: boolean;
    canManage: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'موازنات المحافظات', href: index() },
];

const query = (period: BudgetPeriod): PeriodQuery => ({
    year: period.year,
    month: period.month,
    currency: period.currency,
});

function ExportButtons({ period }: { period: BudgetPeriod }) {
    const link = (format: 'xlsx' | 'pdf') =>
        download.url(
            { type: 'budget_report' },
            { query: { ...query(period), format } },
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

function ManageButtons({ period }: { period: BudgetPeriod }) {
    const monthly = monthlyEdit.url({ query: query(period) });

    return (
        <>
            <Button asChild variant="outline" className="min-h-11">
                <Link href={monthly}>
                    <ActionIcon name="edit" />
                    موازنة شهر
                </Link>
            </Button>
            <Button asChild variant="outline" className="min-h-11">
                <Link href={fundsIndex.url()}>
                    <ActionIcon name="lookups" />
                    الصناديق
                </Link>
            </Button>
        </>
    );
}

function Actions({ props }: { props: Props }) {
    if (!props.canExport && !props.canManage) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-2">
            {props.canManage && <ManageButtons period={props.period} />}
            {props.canExport && <ExportButtons period={props.period} />}
        </div>
    );
}

export default function BudgetsIndex(props: Props) {
    const { report, period, options } = props;
    const { busy, handlers } = useBusy();

    const visit = (next: PeriodQuery) =>
        router.get(index.url(), next, { preserveState: true, ...handlers });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="موازنات المحافظات" />
            <PageContainer>
                <PageHeader
                    title="موازنات المحافظات"
                    description="موازنة الشهر لكل محافظة وصندوق، كل عملة على حدة. المصروف يُحسب من الكتب المصروفة."
                    actions={<Actions props={props} />}
                />
                <PeriodSelect
                    idPrefix="report"
                    period={period}
                    options={options}
                    disabled={busy}
                    onChange={visit}
                />
                <h2 className="text-base font-bold">
                    {reportTitle(
                        period.currency_label,
                        period.month_name,
                        period.year,
                    )}
                </h2>
                {report.rows.length === 0 ? (
                    <EmptyState title="لا توجد موازنات" />
                ) : (
                    <ReportTable report={report} />
                )}
            </PageContainer>
        </AppLayout>
    );
}
