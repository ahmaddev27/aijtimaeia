import { LtrText } from '@/components/ltr-text';
import { formatNumber } from '@/lib/format';

/** What the approval card knows about the governorate's budget (see BudgetCardService). */
export type CardBudget = {
    remaining: { currency: string; label: string; remaining: string }[];
    warning: string | null;
};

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
): Exceeded | null {
    const left = budget?.remaining.find((row) => row.currency === currency);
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
 * separate left-to-right pieces so a sign or a decimal point cannot jump inside the Arabic sentence.
 */
export function LiveBudgetWarning({
    budget,
    amount,
    currency,
}: {
    budget: CardBudget | null | undefined;
    amount: string;
    currency: string;
}) {
    const exceeded = exceededBudget(budget, amount, currency);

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
            {exceeded.label}) أكبر من المتبقي من موازنة المحافظة (
            <LtrText>{formatNumber(exceeded.remaining, 2)}</LtrText>{' '}
            {exceeded.label}). يمكنك الصرف رغم ذلك.
        </p>
    );
}
