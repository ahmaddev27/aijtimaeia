/** The amount a governorate proposes for one request of a letter, as typed. */
export type Proposal = { amount: string; currency: string };

/** Request id to what is typed for it; it lives on the page, so it survives paging and searching like the choice. */
export type ProposalMap = Record<number, Proposal>;

export const EMPTY_PROPOSAL: Proposal = { amount: '', currency: '' };

export const proposalOf = (map: ProposalMap, id: number): Proposal =>
    map[id] ?? EMPTY_PROPOSAL;

/** Cents of a typed amount, or null unless it is above zero with at most two decimals (the server's rule). */
export function toCents(text: string): number | null {
    const match = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(text.trim());

    if (!match) {
        return null;
    }

    const fraction = Number((match[2] ?? '').padEnd(2, '0'));
    const cents = Number(match[1]) * 100 + fraction;

    return cents > 0 ? cents : null;
}

export const isComplete = (proposal: Proposal): boolean =>
    toCents(proposal.amount) !== null && proposal.currency !== '';

/** The ids that still lack a valid amount or a currency. */
export const incompleteIds = (ids: number[], map: ProposalMap): number[] =>
    ids.filter((id) => !isComplete(proposalOf(map, id)));

/** Fills only the empty fields with the shared values; what was already typed stays. */
export function applyToEmpty(
    ids: number[],
    map: ProposalMap,
    shared: Proposal,
): ProposalMap {
    const next = { ...map };

    for (const id of ids) {
        const current = proposalOf(map, id);

        next[id] = {
            amount: current.amount || shared.amount,
            currency: current.currency || shared.currency,
        };
    }

    return next;
}

/** One total per currency in cents; amounts of different currencies are never added together. */
export function totalsByCurrency(
    ids: number[],
    map: ProposalMap,
): Record<string, number> {
    const totals: Record<string, number> = {};

    for (const id of ids) {
        const { amount, currency } = proposalOf(map, id);
        const cents = toCents(amount);

        if (cents !== null && currency !== '') {
            totals[currency] = (totals[currency] ?? 0) + cents;
        }
    }

    return totals;
}

/** 45050 becomes «450.5»: whole amounts have no decimals, the rest keep two. */
export function formatCents(cents: number): string {
    const whole = Math.floor(cents / 100);
    const fraction = cents % 100;

    return fraction === 0
        ? String(whole)
        : `${whole}.${String(fraction).padStart(2, '0')}`;
}
