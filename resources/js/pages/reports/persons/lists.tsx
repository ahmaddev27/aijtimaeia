import { lists } from '@/routes/reports';
import {
    applyFilters,
    FilterSelect,
    FlatRows,
    ReportRow,
    ReportShell,
} from './shared';
import type { ReportNode, ReportPageProps } from './shared';

type FlagList = { name: string; total: number; href: string | null };

type Report = {
    leadership: FlagList | null;
    committees: ReportNode[];
    allowance: FlagList | null;
};

export default function ListsReport({
    report,
    filters,
    options,
    canExport,
}: ReportPageProps<Report>) {
    const change = (key: string, value: string | null) =>
        applyFilters(lists.url, { ...filters, [key]: value ?? undefined });

    return (
        <ReportShell
            active="lists"
            exports={{
                type: 'persons_lists',
                params: filters,
                allowed: canExport,
            }}
            title="تقرير القوائم"
            description="هيئة القيادة ولجانها، وكشف النثرية وأمناء السر."
            filterValues={filters}
            filters={
                <>
                    <FilterSelect
                        label="القائمة"
                        value={filters.list}
                        allLabel="كل القوائم"
                        options={options.lists}
                        onChange={(value) => change('list', value)}
                    />
                    <FilterSelect
                        label="اللجنة"
                        value={filters.committee_id}
                        allLabel="كل اللجان"
                        options={options.committees}
                        onChange={(value) => change('committee_id', value)}
                    />
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id}
                        allLabel="كل المحافظات"
                        options={options.governorates}
                        onChange={(value) => change('governorate_id', value)}
                    />
                </>
            }
        >
            <div className="space-y-6">
                {report.leadership && (
                    <ReportRow {...report.leadership} strong />
                )}
                {(report.leadership || report.committees.length > 0) && (
                    <section className="space-y-2" aria-label="اللجان">
                        <h2 className="text-sm font-medium text-muted-foreground">
                            أعضاء اللجان
                        </h2>
                        <FlatRows nodes={report.committees} />
                    </section>
                )}
                {report.allowance && <ReportRow {...report.allowance} strong />}
            </div>
        </ReportShell>
    );
}
