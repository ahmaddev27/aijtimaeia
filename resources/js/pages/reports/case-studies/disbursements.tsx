import { Head } from '@inertiajs/react';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import AppLayout from '@/layouts/app-layout';
import { disbursements } from '@/routes/reports';
import type { BreadcrumbItem } from '@/types';
import type { Breakdown, Filters, Option, Totals } from './shared';
import {
    BreakdownList,
    ExportButtons,
    FilterForm,
    TotalsCards,
} from './shared';

type Props = {
    report: { totals: Totals; by_governorate: Breakdown[] };
    filters: Filters;
    options: { governorates: Option[]; currencies: Option[] };
    canExport: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'تقرير الصرف', href: disbursements() },
];

export default function DisbursementsReport({
    report,
    filters,
    options,
    canExport,
}: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="تقرير الصرف" />
            <PageContainer>
                <PageHeader
                    title="تقرير الصرف"
                    description="الدراسات المصروفة حسب تاريخ الصرف، والمبالغ مجموعة لكل عملة على حدة."
                    actions={
                        <ExportButtons
                            type="report_disbursements"
                            filters={filters}
                            canExport={canExport}
                        />
                    }
                />
                <FilterForm
                    url={disbursements.url()}
                    filters={filters}
                    governorates={options.governorates}
                    currencies={options.currencies}
                />
                <TotalsCards totals={report.totals} />
                <BreakdownList
                    title="حسب المحافظة"
                    firstColumn="المحافظة"
                    rows={report.by_governorate}
                    totals={report.totals}
                />
            </PageContainer>
        </AppLayout>
    );
}
