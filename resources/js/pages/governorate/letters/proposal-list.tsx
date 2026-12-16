import { useState } from 'react';
import { FormField } from '@/components/form-field';
import { LtrText } from '@/components/ltr-text';
import { NumericInput } from '@/components/numeric-input';
import { OptionSelect } from '@/components/option-select';
import { Button } from '@/components/ui/button';
import { actionIcons } from '@/lib/action-icons';
import type { ComboboxOption } from '@/lib/combobox';
import {
    EMPTY_PROPOSAL,
    formatCents,
    proposalOf,
    toCents,
    totalsByCurrency,
} from './proposals';
import type { Proposal, ProposalMap } from './proposals';
import type { SendableRequest } from './types';

type Errors = Record<string, string | undefined>;

type ListProps = {
    chosen: SendableRequest[];
    proposals: ProposalMap;
    currencies: ComboboxOption[];
    /** The server's errors, keyed like `proposals.N.amount` (N: the place in the chosen list). */
    errors: Errors;
    /** True once a send was tried: the empty fields then say what is missing. */
    showMissing: boolean;
    onChange: (id: number, patch: Partial<Proposal>) => void;
    onApply: (shared: Proposal) => void;
    onRemove: (id: number) => void;
};

type RowProps = Omit<ListProps, 'chosen' | 'onApply'> & {
    row: SendableRequest;
    index: number;
};

const AMOUNT_REQUIRED = 'المبلغ المقترح مطلوب.';
const AMOUNT_INVALID = 'اكتب مبلغاً أكبر من صفر بخانتين عشريتين على الأكثر.';
const CURRENCY_REQUIRED = 'العملة مطلوبة.';

function amountError(proposal: Proposal, show: boolean, server?: string) {
    if (server || !show || toCents(proposal.amount) !== null) {
        return server;
    }

    return proposal.amount.trim() === '' ? AMOUNT_REQUIRED : AMOUNT_INVALID;
}

function currencyError(proposal: Proposal, show: boolean, server?: string) {
    const missing = show && proposal.currency === '';

    return server ?? (missing ? CURRENCY_REQUIRED : undefined);
}

/** One chosen request: the amount and currency proposed for it, and a way to take it back. */
function ProposalRow({
    row,
    index,
    proposals,
    currencies,
    errors,
    showMissing,
    onChange,
    onRemove,
}: RowProps) {
    const proposal = proposalOf(proposals, row.id);
    const place = `proposals.${index}`;

    return (
        <li className="flex flex-col gap-3 rounded-xl border p-3">
            <div className="flex items-center justify-between gap-2">
                <span className="min-w-0 font-bold break-words">
                    <LtrText>{String(index + 1)}</LtrText> . {row.full_name}
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0"
                    aria-label={`إلغاء اختيار ${row.full_name}`}
                    icon={actionIcons.cancel}
                    onClick={() => onRemove(row.id)}
                />
            </div>
            <div className="grid grid-cols-2 gap-2">
                <FormField
                    label="المبلغ المقترح"
                    htmlFor={`proposal-amount-${row.id}`}
                    error={amountError(
                        proposal,
                        showMissing,
                        errors[`${place}.amount`],
                    )}
                    required
                >
                    <NumericInput
                        id={`proposal-amount-${row.id}`}
                        decimal
                        className="min-h-11"
                        aria-label={`المبلغ المقترح لـ ${row.full_name}`}
                        value={proposal.amount}
                        onValueChange={(amount) => onChange(row.id, { amount })}
                    />
                </FormField>
                <FormField
                    label="العملة"
                    htmlFor={`proposal-currency-${row.id}`}
                    error={currencyError(
                        proposal,
                        showMissing,
                        errors[`${place}.currency`],
                    )}
                    required
                >
                    <OptionSelect
                        id={`proposal-currency-${row.id}`}
                        label="العملة"
                        value={proposal.currency}
                        options={currencies}
                        onValueChange={(currency) =>
                            onChange(row.id, { currency })
                        }
                        aria-invalid={showMissing && proposal.currency === ''}
                    />
                </FormField>
            </div>
        </li>
    );
}

/** One amount and currency for every chosen request that has none yet; what was typed stays. */
function ApplyToAll({
    currencies,
    onApply,
}: Pick<ListProps, 'currencies' | 'onApply'>) {
    const [shared, setShared] = useState<Proposal>(EMPTY_PROPOSAL);
    const change = (patch: Partial<Proposal>) =>
        setShared((current) => ({ ...current, ...patch }));

    return (
        <div className="flex flex-col gap-2 rounded-xl border bg-muted/30 p-3">
            <div className="grid grid-cols-2 gap-2">
                <FormField label="مبلغ موحّد" htmlFor="proposal-shared-amount">
                    <NumericInput
                        id="proposal-shared-amount"
                        decimal
                        className="min-h-11"
                        value={shared.amount}
                        onValueChange={(amount) => change({ amount })}
                    />
                </FormField>
                <FormField label="العملة" htmlFor="proposal-shared-currency">
                    <OptionSelect
                        id="proposal-shared-currency"
                        label="العملة"
                        value={shared.currency}
                        options={currencies}
                        onValueChange={(currency) => change({ currency })}
                    />
                </FormField>
            </div>
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                icon={actionIcons.apply}
                disabled={shared.amount === '' && shared.currency === ''}
                onClick={() => onApply(shared)}
            >
                تطبيق على الكل
            </Button>
            <p className="text-sm text-muted-foreground">
                يملأ الخانات الفارغة فقط، ولا يغيّر ما كتبته لأي طلب.
            </p>
        </div>
    );
}

function TotalItem({ cents, label }: { cents: number; label: string }) {
    return (
        <span>
            <LtrText>{formatCents(cents)}</LtrText> {label}
        </span>
    );
}

/** The total proposed in each currency, never summed across currencies. */
export function ProposalTotals({
    chosen,
    proposals,
    currencies,
}: Pick<ListProps, 'chosen' | 'proposals' | 'currencies'>) {
    const totals = totalsByCurrency(
        chosen.map((row) => row.id),
        proposals,
    );
    const used = currencies.filter((entry) => entry.value in totals);

    if (used.length === 0) {
        return null;
    }

    return (
        <p role="status" className="flex flex-wrap gap-x-2 text-sm font-bold">
            <span>مجموع المبلغ المقترح:</span>
            {used.map((entry) => (
                <TotalItem
                    key={entry.value}
                    cents={totals[entry.value]}
                    label={entry.label}
                />
            ))}
        </p>
    );
}

/** What is chosen so far, across pages and searches, each with the amount proposed for it. */
export function ProposalList({ chosen, onApply, ...rest }: ListProps) {
    if (chosen.length === 0) {
        return null;
    }

    return (
        <section aria-label="الطلبات المختارة" className="flex flex-col gap-3">
            <h2 className="text-sm font-bold">
                الطلبات المختارة ({chosen.length})
            </h2>
            <ApplyToAll currencies={rest.currencies} onApply={onApply} />
            <ul className="flex flex-col gap-3">
                {chosen.map((row, index) => (
                    <ProposalRow
                        key={row.id}
                        row={row}
                        index={index}
                        {...rest}
                    />
                ))}
            </ul>
            <ProposalTotals
                chosen={chosen}
                proposals={rest.proposals}
                currencies={rest.currencies}
            />
        </section>
    );
}
