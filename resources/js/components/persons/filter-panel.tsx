import { useMemo } from 'react';
import { FilterSelect } from '@/components/filter-bar';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { FilterValue, Lookups, SearchState } from '@/lib/persons';
import { numberFilter, stringFilter } from '@/lib/persons';
import { fromSelectId, toOptions } from '@/lib/select-value';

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
    disabledHint,
    onChange,
}: {
    label: string;
    value: number | undefined;
    items: { id: number; name: string }[];
    disabled?: boolean;
    disabledHint?: string;
    onChange: (value: number | null) => void;
}) {
    const options = useMemo(() => toOptions(items), [items]);

    return (
        <FilterSelect
            label={label}
            value={value}
            options={options}
            disabled={disabled}
            disabledHint={disabledHint}
            onChange={(next) => onChange(fromSelectId(next ?? ''))}
        />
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
    const governorate = numberFilter(filters, 'governorate_id');
    const sector = numberFilter(filters, 'sector_id');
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
                disabledHint="اختر المحافظة أولاً"
                onChange={(v) => onChange('sector_id', v)}
            />
            <ListSelect
                label="المنطقة"
                value={numberFilter(filters, 'region_id')}
                items={regions}
                disabled={sector === undefined}
                disabledHint="اختر القاطع أولاً"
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
                value={stringFilter(filters, 'id_status')}
                options={ID_STATUSES}
                onChange={(v) => onChange('id_status', v)}
            />
            {canFilterByCaseStudy && (
                <FilterSelect
                    label="عنده دراسات حالة"
                    value={stringFilter(filters, 'case_study_status')}
                    options={CASE_STUDY_STATUSES}
                    onChange={(v) => onChange('case_study_status', v)}
                />
            )}
            <ListSelect
                label="المهمة التنظيمية"
                value={numberFilter(filters, 'org_task_id')}
                items={lookups.orgTasks}
                onChange={(v) => onChange('org_task_id', v)}
            />
        </>
    );
}

/** The shortcut lists, as chips in a row above the filters. */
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
            <Toggle
                label="بحاجة مراجعة"
                active={filters.has_open_review === true}
                onChange={(v) => onChange('has_open_review', v)}
            />
        </>
    );
}
