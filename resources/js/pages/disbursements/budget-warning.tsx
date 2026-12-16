import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';

export type BudgetRemaining = {
    currency: string;
    label: string;
    remaining: string;
};

/** What the approval card knows about the budget lines (see BudgetCardService). */
export type CardBudget = {
    /** What is left of the record's own governorate this month. */
    remaining: BudgetRemaining[];
    /** What is left of each other active governorate this month, which a disbursement may be charged to. */
    governorates: { id: number; name: string; remaining: BudgetRemaining[] }[];
    /** What is left of each fund (a «بند» besides the governorates) this month. */
    funds: { id: number; name: string; remaining: BudgetRemaining[] }[];
    warning: string | null;
};

/** What is left of the chosen line: the record's own governorate when `line` is empty, else `g3` (a governorate) or `f1` (a fund). */
export function lineRemaining(
    budget: CardBudget | null | undefined,
    line = '',
): BudgetRemaining[] {
    if (!budget) {
        return [];
    }

    if (line === '') {
        return budget.remaining;
    }

    const items = line.startsWith('g') ? budget.governorates : budget.funds;

    return (
        items.find((item) => line.slice(1) === String(item.id))?.remaining ?? []
    );
}

/** Whole minor units of a plain decimal, or null while the text is not a positive number. */
function minorUnits(value: string): number | null {
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(value.trim());

    if (!match) {
        return null;
    }

    return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
}

type Exceeded = { amount: number; remaining: number; label: string };

/** The typed amount and what is left in its currency, when the amount is more; null otherwise. */
export function exceededBudget(
    budget: CardBudget | null | undefined,
    amount: string,
    currency: string,
    line = '',
): Exceeded | null {
    const left = lineRemaining(budget, line).find((row) => row.currency === currency);
    const typed = minorUnits(amount);
    const remaining = left ? minorUnits(left.remaining) : null;

    if (!left || typed === null || remaining === null || typed <= remaining) {
        return null;
    }

    return {
        amount: typed / 100,
        remaining: remaining / 100,
        label: left.label,
    };
}

/**
 * Shown while the approver types the amount of a new study. It never blocks the disbursement. The numbers are
 * separate LTR pieces so a sign or a decimal point cannot jump inside the Arabic sentence.
 */
export function LiveBudgetWarning({
    budget,
    amount,
    currency,
    line = '',
}: {
    budget: CardBudget | null | undefined;
    amount: string;
    currency: string;
    line?: string;
}) {
    const exceeded = exceededBudget(budget, amount, currency, line);

    if (!exceeded) {
        return null;
    }

    return (
        <p
            role="alert"
            className="rounded-md border border-amber-500 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
        >
            تنبيه: مبلغ الصرف (
            <LtrText>{formatNumber(exceeded.amount, 2)}</LtrText>{' '}
            {exceeded.label}) أكبر من المتبقي من موازنة البند (
            <LtrText>{formatNumber(exceeded.remaining, 2)}</LtrText>{' '}
            {exceeded.label}). يمكنك الصرف رغم ذلك.
        </p>
    );
}
