export type Currency = 'USD' | 'ILS';

export type Option = { value: string; label: string };

export type BudgetPeriod = {
    year: number;
    month: number;
    currency: Currency;
    month_name: string;
    currency_label: string;
};

export type PeriodOptions = {
    months: { value: number; label: string }[];
    years: number[];
    currencies: { value: Currency; label: string }[];
};

/** The six figures of one budget line (a governorate or a fund) in one month. */
export type BudgetAmounts = {
    spent: string;
    monthly: string;
    carried: string;
    available: string;
    extra: string;
    remaining: string;
};

export type ReportRow = BudgetAmounts & {
    number: number | null;
    key: string;
    name: string;
};

export type BudgetReport = { rows: ReportRow[]; total: ReportRow };

export type LineKind = 'governorate' | 'fund';

export type BudgetLine = { kind: LineKind; id: number; name: string };

export type LineFigures = BudgetAmounts & {
    currency: Currency;
    currency_label: string;
};

export type BudgetEntry = {
    id: number;
    currency: Currency;
    currency_label: string;
    kind: 'monthly' | 'extra';
    kind_label: string;
    month_label: string;
    amount: string;
    is_correction: boolean;
    entry_date: string;
    note: string | null;
    creator: string | null;
    created_at: string | null;
};

export type GridLine = { key: string; name: string; monthly: string };

export type BudgetFund = { id: number; name: string; is_active: boolean };
