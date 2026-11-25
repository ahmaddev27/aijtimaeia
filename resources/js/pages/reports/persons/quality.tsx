import type { ReactNode } from 'react';
import { quality } from '@/routes/reports';
import {
    applyFilters,
    Count,
    FilterSelect,
    ReportRow,
    ReportShell,
} from './shared';
import type { ReportPageProps } from './shared';

type Row = {
    value: string;
    name: string;
    total: number;
    href: string | null;
};

type ReviewRow = {
    value: string;
    name: string;
    total: number;
    statuses: Row[];
};

type Report = {
    id_statuses: Row[];
    reviews: ReviewRow[];
    unlinked: Row[];
    reviews_note: string;
};

function Section({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-2" aria-label={title}>
            <h2 className="text-base font-semibold">{title}</h2>
            {children}
        </section>
    );
}

function ReviewCard({ row }: { row: ReviewRow }) {
    return (
        <div className="space-y-2 rounded-md border p-3">
            <div className="flex items-center justify-between gap-3 font-medium">
                <span>{row.name}</span>
                <span>{row.total}</span>
            </div>
            <div className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                {row.statuses.map((status) => (
                    <span key={status.value} className="flex gap-2">
                        <span className="text-muted-foreground">
                            {status.name}
                        </span>
                        <Count total={status.total} href={status.href} />
                    </span>
                ))}
            </div>
        </div>
    );
}

export default function QualityReport({
    report,
    filters,
    options,
    canExport,
}: ReportPageProps<Report>) {
    const change = (key: string, value: string | null) =>
        applyFilters(quality.url, { ...filters, [key]: value ?? undefined });

    return (
        <ReportShell
            active="quality"
            exports={{
                type: 'persons_quality',
                params: filters,
                allowed: canExport,
            }}
            title="تقرير جودة البيانات"
            description="حالة الهويات، وبنود المراجعة حسب النوع والحالة، والقيم غير المربوطة بالهيكل."
            filters={
                <>
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id}
                        allLabel="كل المحافظات"
                        options={options.governorates}
                        onChange={(value) => change('governorate_id', value)}
                    />
                    <FilterSelect
                        label="نوع البند"
                        value={filters.type}
                        allLabel="كل الأنواع"
                        options={options.types}
                        onChange={(value) => change('type', value)}
                    />
                    <FilterSelect
                        label="حالة البند"
                        value={filters.status}
                        allLabel="كل الحالات"
                        options={options.statuses}
                        onChange={(value) => change('status', value)}
                    />
                </>
            }
        >
            <div className="space-y-6">
                <Section title="الأشخاص حسب حالة الهوية">
                    {report.id_statuses.map((row) => (
                        <ReportRow key={row.value} {...row} />
                    ))}
                </Section>
                <Section title="بنود المراجعة">
                    {report.reviews.map((row) => (
                        <ReviewCard key={row.value} row={row} />
                    ))}
                    <p className="text-sm text-muted-foreground">
                        {report.reviews_note}
                    </p>
                </Section>
                <Section title="القيم غير المربوطة بالهيكل">
                    {report.unlinked.map((row) => (
                        <ReportRow key={row.value} {...row} />
                    ))}
                </Section>
            </div>
        </ReportShell>
    );
}
