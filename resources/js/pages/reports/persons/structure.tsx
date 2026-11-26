import { structure } from '@/routes/reports';
import {
    applyFilters,
    Count,
    FilterSelect,
    ReportShell,
    TotalRow,
} from './shared';
import type { ReportNode, ReportPageProps } from './shared';

type Report = { total: number; href: string | null; nodes: ReportNode[] };

function Branch({ node }: { node: ReportNode }) {
    if (node.children.length === 0) {
        return (
            <div className="flex min-h-11 items-center justify-between gap-3 rounded-md border px-3 py-2">
                <span>{node.name}</span>
                <Count total={node.total} href={node.href} />
            </div>
        );
    }

    return (
        <details className="rounded-md border" open>
            <summary className="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-3 py-2 font-medium">
                <span>{node.name}</span>
                <Count total={node.total} href={node.href} />
            </summary>
            <div className="space-y-2 pb-2 ps-4 pe-2">
                {node.children.map((child) => (
                    <Branch key={child.id ?? 'none'} node={child} />
                ))}
            </div>
        </details>
    );
}

export default function StructureReport({
    report,
    filters,
    options,
    canExport,
}: ReportPageProps<Report>) {
    const sectors = options.sectors.filter(
        (sector) =>
            filters.governorate_id === undefined ||
            sector.governorate_id === Number(filters.governorate_id),
    );

    return (
        <ReportShell
            active="structure"
            exports={{
                type: 'persons_structure',
                params: filters,
                allowed: canExport,
            }}
            title="تقرير الأشخاص حسب الهيكل"
            description="عدد الأشخاص في كل محافظة، ثم قاطع، ثم منطقة. من لا قاطع أو منطقة له يظهر تحت «غير محدد»."
            filterValues={filters}
            filters={
                <>
                    <FilterSelect
                        label="المحافظة"
                        value={filters.governorate_id}
                        allLabel="كل المحافظات"
                        options={options.governorates}
                        onChange={(value) =>
                            applyFilters(structure.url, {
                                governorate_id: value ?? undefined,
                            })
                        }
                    />
                    <FilterSelect
                        label="القاطع"
                        value={filters.sector_id}
                        allLabel="كل القواطع"
                        options={sectors}
                        onChange={(value) =>
                            applyFilters(structure.url, {
                                ...filters,
                                sector_id: value ?? undefined,
                            })
                        }
                    />
                </>
            }
        >
            <div className="space-y-2">
                {report.nodes.map((node) => (
                    <Branch key={node.id ?? 'none'} node={node} />
                ))}
                <TotalRow total={report.total} href={report.href} />
            </div>
        </ReportShell>
    );
}
