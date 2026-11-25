import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import AppLayout from '@/layouts/app-layout';
import { index as studiesIndex } from '@/routes/case-studies';
import { index as studiesIndex } from '@/routes/case-studies';
import { index as studiesIndex } from '@/routes/case-studies';
import { caseStudies } from '@/routes/reports';
import type { BreadcrumbItem } from '@/types';
import type { Breakdown, Filters, Option, RowHref, Totals } from './shared';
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
    canViewList: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'تقرير الدراسات', href: caseStudies() },
];

/** Opens the case-study list with the filters of the report plus the row's own. */
function listHref(filters: Filters): RowHref {
    return (row, currency) => {
        const query = Object.fromEntries(
            Object.entries({
                date_from: filters.from,
                date_to: filters.to,
                governorate_id: row.governorate_id ?? filters.governorate_id,
                status: row.status ?? filters.status,
                currency: currency ?? filters.currency,
            }).filter(([, value]) => value !== undefined && value !== ''),
        );

        return row.governorate_id === null
            ? null
            : studiesIndex.url({ query });
    };
}

export default function CaseStudiesReport({
    report,
    filters,
    options,
    canExport,
    canViewList,
}: Props) {
    const byStatus = report.by_status.map((row) => ({
        ...row,
        name: row.label,
    }));
    const href = canViewList ? listHref(filters) : undefined;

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
                    href={href}
                    href={href}
                    href={href}
                />
                <BreakdownList
                    title="حسب المحافظة"
                    firstColumn="المحافظة"
                    rows={report.by_governorate}
                    totals={report.totals}
                    href={href}
                    href={href}
                    href={href}
                />
            </div>
        </AppLayout>
    );
}
