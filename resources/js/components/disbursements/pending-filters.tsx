import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    PendingFilters,
    PendingOption,
    PendingOptions,
} from '@/lib/pending';

const ALL = 'all';

function FilterSelect({
    label,
    allLabel,
    value,
    options,
    onChange,
}: {
    label: string;
    allLabel: string;
    value: string | number | undefined;
    options: PendingOption[];
    onChange: (value: string | undefined) => void;
}) {
    return (
        <Select
            value={value === undefined ? ALL : String(value)}
            onValueChange={(next) => onChange(next === ALL ? undefined : next)}
        >
            <SelectTrigger aria-label={label} className="min-h-11">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{allLabel}</SelectItem>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

type Props = {
    filters: PendingFilters;
    options: PendingOptions;
    onChange: (next: PendingFilters) => void;
};

export function PendingFilterBar({ filters, options, onChange }: Props) {
    return (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <FilterSelect
                label="المحافظة"
                allLabel="كل المحافظات"
                value={filters.governorate_id}
                options={options.governorates}
                onChange={(governorate_id) => onChange({ ...filters, governorate_id })}
            />
            <FilterSelect
                label="العملة"
                allLabel="كل العملات"
                value={filters.currency}
                options={options.currencies}
                onChange={(currency) => onChange({ ...filters, currency })}
            />
            <FilterSelect
                label="المُنشئ"
                allLabel="كل المستخدمين"
                value={filters.created_by}
                options={options.creators}
                onChange={(created_by) => onChange({ ...filters, created_by })}
            />
            <Input
                type="date"
                aria-label="من تاريخ"
                className="min-h-11"
                value={filters.from ?? ''}
                onChange={(event) =>
                    onChange({ ...filters, from: event.target.value || undefined })
                }
            />
            <Input
                type="date"
                aria-label="إلى تاريخ"
                className="min-h-11"
                value={filters.to ?? ''}
                onChange={(event) =>
                    onChange({ ...filters, to: event.target.value || undefined })
                }
            />
        </div>
    );
}
