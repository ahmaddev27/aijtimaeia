import type { CardBudget } from '../disbursements/budget-warning';
import {
    missingFields,
    plainAmount,
} from '../disbursements/disbursement-fields';
import type { Errors } from '../disbursements/disbursement-fields';
import type { SenderFields } from './create-sender-field';
import type { StudyFields } from './create-study-section';

/** The `disbursement` prop of the edit page: null for a pending study. */
export type EditDisbursement = {
    can_edit: boolean;
    amount: string;
    currency: string;
    currency_label: string;
    budget_fund_id: number | null;
    budget_governorate_id: number | null;
    /** Null on a study without a governorate that was charged to no fund either. */
    line: string | null;
    governorate: string | null;
    disbursed_on: string;
    /** Digest of the money as it was read; the server refuses a change made from an older one. */
    seen: string;
    budget: CardBudget;
    letter: { number: string; shared: boolean } | null;
};

export type MoneyFields = {
    amount: string;
    currency: string;
    budget_fund_id: number | null;
    budget_governorate_id: number | null;
    disbursed_on: string;
};

export type EditFields = StudyFields & SenderFields & Partial<MoneyFields>;

export type EditPayload = EditFields & { disbursement_seen?: string };

const MONEY_KEYS = [
    'amount',
    'currency',
    'budget_fund_id',
    'budget_governorate_id',
    'disbursed_on',
] as const;

const ISO_DAY = /^\d{4}-\d{2}-\d{2}$/;

export function moneyFields(disbursement: EditDisbursement): MoneyFields {
    return {
        amount: plainAmount(disbursement.amount),
        currency: disbursement.currency,
        budget_fund_id: disbursement.budget_fund_id,
        budget_governorate_id: disbursement.budget_governorate_id,
        disbursed_on: disbursement.disbursed_on,
    };
}

function moneyChanged(read: EditDisbursement, data: EditFields): boolean {
    const before = moneyFields(read);
    const now = { ...data, amount: plainAmount(data.amount ?? '') };

    return MONEY_KEYS.some((key) => before[key] !== now[key]);
}

/** The money keys leave the form unless the money differs from what the page got; then all of them go. */
export function editPayload(
    data: EditFields,
    read: EditDisbursement | null,
): EditPayload {
    if (read?.can_edit && moneyChanged(read, data)) {
        return { ...data, disbursement_seen: read.seen };
    }

    const study: EditFields = { ...data };
    MONEY_KEYS.forEach((key) => delete study[key]);

    return study;
}

/**
 * What stops the submit, or null when it may go. `typedDay` is what the date field holds: empty, a day, or half-typed
 * text, for which the field already shows its own message.
 */
export function moneyProblems(
    read: EditDisbursement | null,
    data: EditFields,
    typedDay: string,
): Errors | null {
    if (!read?.can_edit) {
        return null;
    }

    const missing: Errors = moneyChanged(read, data)
        ? missingFields(data.amount ?? '', data.currency ?? '')
        : {};
    const problems: Errors = Object.fromEntries(
        Object.entries(missing).filter(([, message]) => message !== undefined),
    );

    if (typedDay === '') {
        problems.disbursed_on = 'تاريخ الصرف مطلوب.';
    }

    const halfTyped = typedDay !== '' && !ISO_DAY.test(typedDay);

    return halfTyped || Object.keys(problems).length > 0 ? problems : null;
}
