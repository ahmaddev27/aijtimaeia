import { useId, useMemo, useState } from 'react';
import { Combobox } from '@/components/combobox';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { actionIcons } from '@/lib/action-icons';
import type { FilterValue, Lookups, SearchState } from '@/lib/persons';
import { filterByName } from '@/lib/persons';

type Props = {
    lookups: Lookups;
    filters: SearchState['filters'];
    onChange: (key: string, value: FilterValue | null) => void;
    onClear: () => void;
    canFilterByCaseStudy: boolean;
};

const ALL = 'all';

const ID_STATUSES = [
    ['invalid_checksum', 'رقم خاطئ'],
    ['invalid_format', 'صيغة خاطئة'],
    ['missing', 'بدون هوية'],
    ['valid', 'سليمة'],
];

const CASE_STUDY_STATUSES = [
    ['pending', 'قيد الانتظار'],
    ['disbursed', 'تم الصرف'],
    ['rejected', 'مرفوضة'],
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
    const id = useId();
    const options = useMemo(
        () =>
            items.map((item) => ({
                value: String(item.id),
                label: item.name,
            })),
        [items],
    );

    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Combobox
                id={id}
                value={value === undefined ? '' : String(value)}
                disabled={disabled}
                onValueChange={(next) =>
                    onChange(next === '' ? null : Number(next))
                }
                options={options}
                emptyLabel="الكل"
                className="min-h-11"
            />
        </div>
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
            variant={active ? 'default' : 'outline'}
            className="min-h-11"
            icon={active ? actionIcons.confirm : actionIcons.add}
            aria-pressed={active}
            onClick={() => onChange(!active)}
        >
            {label}
        </Button>
    );
}

export function FilterPanel({
    lookups,
    filters,
    onChange,
    onClear,
    canFilterByCaseStudy,
}: Props) {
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
        <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-4">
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
            <div className="space-y-1.5">
                <Label>حالة الهوية</Label>
                <Select
                    value={String(filters.id_status ?? ALL)}
                    onValueChange={(v) =>
                        onChange('id_status', v === ALL ? null : v)
                    }
                >
                    <SelectTrigger className="min-h-11 w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>الكل</SelectItem>
                        {ID_STATUSES.map(([value, label]) => (
                            <SelectItem key={value} value={value}>
                                {label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            {canFilterByCaseStudy && (
                <div className="space-y-1.5">
                    <Label>عنده دراسات حالة</Label>
                    <Select
                        value={String(filters.case_study_status ?? ALL)}
                        onValueChange={(v) =>
                            onChange('case_study_status', v === ALL ? null : v)
                        }
                    >
                        <SelectTrigger className="min-h-11 w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>الكل</SelectItem>
                            {CASE_STUDY_STATUSES.map(([value, label]) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}
            <div className="sm:col-span-2">
                <TaskList
                    items={lookups.orgTasks}
                    selected={filters.org_task_id as number | undefined}
                    onChange={(v) => onChange('org_task_id', v)}
                />
            </div>
            <div className="flex flex-wrap items-end gap-2 sm:col-span-2">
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
                <Button
                    type="button"
                    variant="ghost"
                    className="min-h-11"
                    icon={actionIcons.clearFilters}
                    onClick={onClear}
                >
                    مسح الفلاتر
                </Button>
            </div>
        </div>
    );
}
