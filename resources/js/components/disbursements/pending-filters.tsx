import {
    DateRangeFilter,
    FilterBar,
    FilterSelect,
} from '@/components/filter-bar';
import { countActiveFilters } from '@/lib/filters';
import type { PendingFilters, PendingOptions } from '@/lib/pending';

type Props = {
    filters: PendingFilters;
    options: PendingOptions;
    onChange: (next: PendingFilters) => void;
};

/** The filters of the pending queue; each change reloads the list, as before. */
export function PendingFilterBar({ filters, options, onChange }: Props) {
    const pick = (key: keyof PendingFilters) => (value: string | null) =>
        onChange({ ...filters, [key]: value ?? undefined } as PendingFilters);

    return (
        <FilterBar
            activeCount={countActiveFilters(filters)}
            onClear={() => onChange({})}
        >
            <FilterSelect
                label="المحافظة"
                allLabel="كل المحافظات"
                value={filters.governorate_id}
                options={options.governorates}
                onChange={pick('governorate_id')}
            />
            <FilterSelect
                label="العملة"
                allLabel="كل العملات"
                value={filters.currency}
                options={options.currencies}
                onChange={pick('currency')}
            />
            <FilterSelect
                label="المُنشئ"
                allLabel="كل المستخدمين"
                value={filters.created_by}
                options={options.creators}
                onChange={pick('created_by')}
            />
            <DateRangeFilter
                from={filters.from}
                to={filters.to}
                onChange={({ from, to }) =>
                    onChange({
                        ...filters,
                        from: from || undefined,
                        to: to || undefined,
                    })
                }
            />
        </FilterBar>
    );
}
