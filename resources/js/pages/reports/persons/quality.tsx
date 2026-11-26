import { CheckCircle2, ClipboardList, ShieldAlert, Unlink } from 'lucide-react';
import type { ReactNode } from 'react';
import { idStatusTone, splitReviews, summarize } from '@/lib/quality-report';
import type { CountRow, ReviewRow } from '@/lib/quality-report';
import { quality } from '@/routes/reports';
import {
    attention,
    EmptyTypes,
    KpiTile,
    ReportNote,
    ReviewCards,
    ReviewTable,
    StatTile,
} from './quality-parts';
import { applyFilters, FilterSelect, ReportShell } from './shared';
import type { ReportPageProps } from './shared';

type Report = {
    id_statuses: CountRow[];
    reviews: ReviewRow[];
    unlinked: CountRow[];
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
        <section className="space-y-3" aria-label={title}>
            <h2 className="text-base font-semibold">{title}</h2>
            {children}
        </section>
    );
}

function idBadge(row: CountRow): string | undefined {
    const tone = idStatusTone(row);

    if (tone === 'good') {
        return 'سليمة';
    }

    return tone === 'neutral' ? undefined : 'بحاجة مراجعة';
}

function Summary({ report }: { report: Report }) {
    const totals = summarize(report);

    return (
        <section
            aria-label="الملخص"
            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <KpiTile
                label="هويات بحاجة مراجعة"
                value={totals.idAttention}
                tone={attention(totals.idAttention)}
                icon={ShieldAlert}
            />
            <KpiTile
                label="بنود مفتوحة"
                value={totals.openReviews}
                tone={attention(totals.openReviews)}
                icon={ClipboardList}
            />
            <KpiTile
                label="بنود تمت معالجتها"
                value={totals.handledReviews}
                tone="good"
                icon={CheckCircle2}
            />
            <KpiTile
                label="أشخاص بلا ربط بالهيكل"
                value={totals.unlinked}
                tone={attention(totals.unlinked)}
                icon={Unlink}
            />
        </section>
    );
}

export default function QualityReport({
    report,
    filters,
    options,
    canExport,
}: ReportPageProps<Report>) {
    const reviews = splitReviews(report.reviews);
    const people = report.id_statuses.reduce((sum, row) => sum + row.total, 0);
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
            filterValues={filters}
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
            <div className="space-y-8">
                <Summary report={report} />
                <Section title="حالة الهوية">
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {report.id_statuses.map((row) => (
                            <StatTile
                                key={row.value}
                                row={row}
                                tone={idStatusTone(row)}
                                whole={people}
                                badge={idBadge(row)}
                            />
                        ))}
                    </div>
                </Section>
                <Section title="بنود المراجعة">
                    <ReviewTable rows={reviews.active} />
                    <ReviewCards rows={reviews.active} />
                    <EmptyTypes rows={reviews.empty} />
                    <ReportNote>{report.reviews_note}</ReportNote>
                </Section>
                <Section title="القيم غير المربوطة بالهيكل">
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {report.unlinked.map((row) => (
                            <StatTile
                                key={row.value}
                                row={row}
                                tone={attention(row.total)}
                                whole={people}
                            />
                        ))}
                    </div>
                </Section>
            </div>
        </ReportShell>
    );
}
