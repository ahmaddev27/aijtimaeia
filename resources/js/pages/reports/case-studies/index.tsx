import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import AppLayout from '@/layouts/app-layout';
import { caseStudies } from '@/routes/reports';
import type { BreadcrumbItem } from '@/types';
import type { Breakdown, Filters, Option, Totals } from './shared';
import {
    BreakdownList,
    ExportButtons,
    FilterForm,
    TotalsCards,
} from './shared';

type Props = {
    report: {
        totals: Totals;
        by_status: (Omit<Breakdown, 'name'> & { label: string })[];
        by_governorate: Breakdown[];
    };
    filters: Filters;
    options: {
        governorates: Option[];
        currencies: Option[];
        statuses: Option[];
    };
    canExport: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'تقرير الدراسات', href: caseStudies() },
];

export default function CaseStudiesReport({
    report,
    filters,
    options,
    canExport,
}: Props) {
    const byStatus = report.by_status.map((row) => ({
        ...row,
        name: row.label,
    }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="تقرير الدراسات" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="تقرير دراسات الحالة"
                    description="حسب تاريخ الكتاب، والمبالغ مجموعة لكل عملة على حدة."
                    actions={
                        <ExportButtons
                            type="report_case_studies"
                            filters={filters}
                            canExport={canExport}
                        />
                    }
                />
                <FilterForm
                    url={caseStudies.url()}
                    filters={filters}
                    governorates={options.governorates}
                    currencies={options.currencies}
                    statuses={options.statuses}
                />
                <TotalsCards totals={report.totals} />
                <BreakdownList
                    title="حسب الحالة"
                    firstColumn="الحالة"
                    rows={byStatus}
                    totals={report.totals}
                />
                <BreakdownList
                    title="حسب المحافظة"
                    firstColumn="المحافظة"
                    rows={report.by_governorate}
                    totals={report.totals}
                />
            </div>
        </AppLayout>
    );
}
