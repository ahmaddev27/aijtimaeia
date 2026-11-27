import { tasks } from '@/routes/reports';
import {
    applyFilters,
    FilterSelect,
    FlatRows,
    ReportShell,
    TotalRow,
} from './shared';
import type { ReportNode, ReportPageProps } from './shared';

type Report = { total: number; href: string | null; nodes: ReportNode[] };

export default function TasksReport({
    report,
    filters,
    options,
    canExport,
}: ReportPageProps<Report>) {
    return (
        <ReportShell
            active="tasks"
            exports={{
                type: 'persons_tasks',
                params: filters,
                allowed: canExport,
            }}
            title="تقرير أفراد الهيكل حسب المهمة"
            description="عدد أفراد الهيكل لكل مهمة أساسية. من لا مهمة له يظهر تحت «غير محدد»."
            filterValues={filters}
            filters={
                <FilterSelect
                    label="المحافظة"
                    value={filters.governorate_id}
                    options={options.governorates}
                    onChange={(value) =>
                        applyFilters(tasks.url, {
                            governorate_id: value ?? undefined,
                        })
                    }
                />
            }
        >
            <div className="space-y-2">
                <FlatRows nodes={report.nodes} />
                <TotalRow total={report.total} href={report.href} />
            </div>
        </ReportShell>
    );
}
