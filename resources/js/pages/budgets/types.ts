export type BudgetRow = {
    governorate_id: number | null;
    name: string;
    currency: 'USD' | 'ILS';
    currency_label: string;
    allocated: string;
    studies: string;
    external: string;
    spent: string;
    remaining: string;
};

export type BudgetReport = { rows: BudgetRow[]; totals: BudgetRow[] };

export type BudgetEntry = {
    id: number;
    currency: 'USD' | 'ILS';
    currency_label: string;
    amount: string;
    is_correction: boolean;
    entry_date: string;
    note: string | null;
    creator: string | null;
    created_at: string | null;
};
