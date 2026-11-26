import { useMemo, useState } from 'react';
import { FilterSelect } from '@/components/filter-bar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { actionIcons } from '@/lib/action-icons';
import type { FilterValue, Lookups, SearchState } from '@/lib/persons';
import { filterByName } from '@/lib/persons';

type Props = {
    lookups: Lookups;
    filters: SearchState['filters'];
    onChange: (key: string, value: FilterValue | null) => void;
    canFilterByCaseStudy: boolean;
};

const ID_STATUSES = [
    { value: 'invalid_checksum', label: 'رقم خاطئ' },
    { value: 'invalid_format', label: 'صيغة خاطئة' },
    { value: 'missing', label: 'بدون هوية' },
    { value: 'valid', label: 'سليمة' },
];

const CASE_STUDY_STATUSES = [
    { value: 'pending', label: 'قيد الانتظار' },
    { value: 'disbursed', label: 'تم الصرف' },
    { value: 'rejected', label: 'مرفوضة' },
];

function ListSelect({
    label,
    value,
    items,
    disabled,
    onChange,
}: {
    label: string;
    value: number | undefined;
    items: { id: number; name: string }[];
    disabled?: boolean;
    onChange: (value: number | null) => void;
}) {
    const options = useMemo(
        () =>
            items.map((item) => ({
                value: String(item.id),
                label: item.name,
            })),
        [items],
    );

    return (
        <FilterSelect
            label={label}
            value={value}
            options={options}
            disabled={disabled}
            onChange={(next) => onChange(next === null ? null : Number(next))}
        />
    );
}

function TaskList({
    items,
    selected,
    onChange,
}: {
    items: Lookups['orgTasks'];
    selected: number | undefined;
    onChange: (value: number | null) => void;
}) {
    const [term, setTerm] = useState('');
    const shown = filterByName(items, term);

    return (
        <div className="space-y-1.5">
            <Label htmlFor="task-search">المهمة التنظيمية</Label>
            <Input
                id="task-search"
                value={term}
                onChange={(event) => setTerm(event.target.value)}
                placeholder="ابحث في المهام"
                className="min-h-11"
            />
            <ul
                role="listbox"
                aria-label="المهام التنظيمية"
                className="max-h-40 overflow-y-auto rounded-md border"
            >
                {shown.length === 0 && (
                    <li className="p-2 text-sm text-muted-foreground">
                        لا توجد مهام مطابقة
                    </li>
                )}
                {shown.map((task) => (
                    <li
                        key={task.id}
                        role="option"
                        aria-selected={selected === task.id}
                    >
                        <button
                            type="button"
                            onClick={() =>
                                onChange(selected === task.id ? null : task.id)
                            }
                            className="min-h-11 w-full px-3 text-start text-sm hover:bg-muted aria-pressed:bg-primary/10 aria-pressed:font-medium"
                            aria-pressed={selected === task.id}
                        >
                            {task.name}
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function Toggle({
    label,
    active,
    onChange,
}: {
    label: string;
    active: boolean;
    onChange: (value: boolean) => void;
}) {
    return (
        <Button
            type="button"
            variant={active ? 'secondary' : 'outline'}
            className="min-h-11"
            icon={active ? actionIcons.confirm : actionIcons.add}
            aria-pressed={active}
            onClick={() => onChange(!active)}
        >
            {label}
        </Button>
    );
}

/** The filters that stay in view: the structure cascade (governorate, sector, region). */
export function PersonMainFilters({
    lookups,
    filters,
    onChange,
}: Omit<Props, 'canFilterByCaseStudy'>) {
    const governorate = filters.governorate_id as number | undefined;
    const sector = filters.sector_id as number | undefined;
    const sectors = useMemo(
        () => lookups.sectors.filter((s) => s.governorate_id === governorate),
        [lookups.sectors, governorate],
    );
    const regions = useMemo(
        () => lookups.regions.filter((r) => r.sector_id === sector),
        [lookups.regions, sector],
    );

    return (
        <>
            <ListSelect
                label="المحافظة"
                value={governorate}
                items={lookups.governorates}
                onChange={(v) => onChange('governorate_id', v)}
            />
            <ListSelect
                label="القاطع"
                value={sector}
                items={sectors}
                disabled={governorate === undefined}
                onChange={(v) => onChange('sector_id', v)}
            />
            <ListSelect
                label="المنطقة"
                value={filters.region_id as number | undefined}
                items={regions}
                disabled={sector === undefined}
                onChange={(v) => onChange('region_id', v)}
            />
        </>
    );
}

/** The keys behind «فلاتر إضافية»: the count on its button. */
const EXTRA_KEYS = ['id_status', 'case_study_status', 'org_task_id'] as const;

export function countExtraFilters(filters: SearchState['filters']): number {
    return EXTRA_KEYS.filter((key) => filters[key] !== undefined).length;
}

/** The filters folded behind «فلاتر إضافية». */
export function PersonExtraFilters({
    lookups,
    filters,
    onChange,
    canFilterByCaseStudy,
}: Props) {
    return (
        <>
            <FilterSelect
                label="حالة الهوية"
                value={filters.id_status as string | undefined}
                options={ID_STATUSES}
                onChange={(v) => onChange('id_status', v)}
            />
            {canFilterByCaseStudy && (
                <FilterSelect
                    label="عنده دراسات حالة"
                    value={filters.case_study_status as string | undefined}
                    options={CASE_STUDY_STATUSES}
                    onChange={(v) => onChange('case_study_status', v)}
                />
            )}
            <div className="md:col-span-2">
                <TaskList
                    items={lookups.orgTasks}
                    selected={filters.org_task_id as number | undefined}
                    onChange={(v) => onChange('org_task_id', v)}
                />
            </div>
        </>
    );
}

/** The two shortcut lists, as chips in a row above the filters. */
export function PersonShortcuts({
    filters,
    onChange,
}: Pick<Props, 'filters' | 'onChange'>) {
    return (
        <>
            <Toggle
                label="هيئة القيادة"
                active={filters.is_leadership === true}
                onChange={(v) => onChange('is_leadership', v)}
            />
            <Toggle
                label="كشف النثرية"
                active={filters.in_allowance_list === true}
                onChange={(v) => onChange('in_allowance_list', v)}
            />
        </>
    );
}
