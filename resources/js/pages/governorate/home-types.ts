export type HomePeriod = {
    year: number;
    month: number;
    name: string;
    /** The first and last day of the month (`Y-m-d`): the date filter of the lists the numbers open. */
    from: string;
    to: string;
};

export type HomeRequests = {
    link: { total: number; pending: number; approved: number; rejected: number };
    manual: number;
    import: number;
};

export type HomeLetters = { letters: number; requests: number };

export type HomeCommittee = {
    pending: number;
    disbursed: number;
    rejected: number;
    /** What was paid, one entry per currency: two currencies are never added together. */
    disbursed_amounts: { currency: string; label: string; amount: string }[];
};

export type HomeBudgetLine = {
    currency: string;
    currency_label: string;
    monthly: string;
    carried: string;
    extra: string;
    spent: string;
    remaining: string;
};

export type HomeOptions = {
    months: { value: number; label: string }[];
    years: number[];
};

/** Which lists the account may open: a number links to its list only when it can. */
export type HomeLinks = { requests: boolean; letters: boolean };

export type HomeProps = {
    period: HomePeriod;
    requests: HomeRequests;
    letters: HomeLetters;
    committee: HomeCommittee;
    budget: HomeBudgetLine[];
    options: HomeOptions;
    links: HomeLinks;
    /** Short hints from the server, so the wording lives in the language file. */
    notes: { committee: string };
};
