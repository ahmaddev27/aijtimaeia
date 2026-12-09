import { FormField } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import type { BudgetPeriod, Currency, PeriodOptions } from './types';

export type PeriodQuery = { year: number; month: number; currency: Currency };

type Props = {
    idPrefix: string;
    period: BudgetPeriod;
    options: PeriodOptions;
    disabled?: boolean;
    onChange: (query: PeriodQuery) => void;
};

/** Month, year and currency selects: every change asks the parent to visit the new period. */
export function PeriodSelect({
    idPrefix,
    period,
    options,
    disabled,
    onChange,
}: Props) {
    const current: PeriodQuery = {
        year: period.year,
        month: period.month,
        currency: period.currency,
    };

    return (
        <div
            role="group"
            aria-label="فترة الموازنة"
            className="grid gap-4 sm:grid-cols-3"
        >
            <FormField label="الشهر" htmlFor={`${idPrefix}-month`}>
                <OptionSelect
                    id={`${idPrefix}-month`}
                    label="الشهر"
                    value={String(period.month)}
                    disabled={disabled}
                    emptyLabel={null}
                    options={options.months.map((m) => ({
                        value: String(m.value),
                        label: m.label,
                    }))}
                    onValueChange={(value) =>
                        onChange({ ...current, month: Number(value) })
                    }
                />
            </FormField>
            <FormField label="السنة" htmlFor={`${idPrefix}-year`}>
                <OptionSelect
                    id={`${idPrefix}-year`}
                    label="السنة"
                    value={String(period.year)}
                    disabled={disabled}
                    emptyLabel={null}
                    options={options.years.map((y) => ({
                        value: String(y),
                        label: String(y),
                    }))}
                    onValueChange={(value) =>
                        onChange({ ...current, year: Number(value) })
                    }
                />
            </FormField>
            <FormField label="العملة" htmlFor={`${idPrefix}-currency`}>
                <OptionSelect
                    id={`${idPrefix}-currency`}
                    label="العملة"
                    value={period.currency}
                    disabled={disabled}
                    emptyLabel={null}
                    options={options.currencies}
                    onValueChange={(value) =>
                        onChange({ ...current, currency: value as Currency })
                    }
                />
            </FormField>
        </div>
    );
}
