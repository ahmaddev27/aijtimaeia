import type { ComboboxOption } from '@/lib/combobox';
import type { CardBudget } from './budget-warning';

/** The two request fields a chosen «بند» becomes: a fund or a governorate, never both. */
export type LineFields = {
    budget_fund_id: number | null;
    budget_governorate_id: number | null;
};

/**
 * The choices of the «البند» list after the first one (the record's own governorate, which has the empty value). A value
 * is `g3` for a governorate and `f1` for a fund, so an id of one kind can never be read as the other.
 */
export function lineOptions(
    budget: CardBudget | null | undefined,
): ComboboxOption[] {
    return [
        ...(budget?.governorates ?? []).map((item) => ({
            value: `g${item.id}`,
            label: item.name,
        })),
        ...(budget?.funds ?? []).map((item) => ({
            value: `f${item.id}`,
            label: item.name,
        })),
    ];
}

/** The request fields of a chosen value; the empty value is the record's own governorate and sends neither. */
export function lineFields(value: string): LineFields {
    const id = Number(value.slice(1));

    return {
        budget_fund_id: value.startsWith('f') ? id : null,
        budget_governorate_id: value.startsWith('g') ? id : null,
    };
}

function savedValue(saved: Partial<LineFields>): string {
    if (saved.budget_fund_id != null) {
        return `f${saved.budget_fund_id}`;
    }

    return saved.budget_governorate_id != null
        ? `g${saved.budget_governorate_id}`
        : '';
}

/** The value of a line a record was charged to before, offered again only while it is still in the list. */
export function lineValueOf(
    budget: CardBudget | null | undefined,
    saved: Partial<LineFields>,
): string {
    const value = savedValue(saved);

    return lineOptions(budget).some((option) => option.value === value)
        ? value
        : '';
}
