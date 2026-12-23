import { describe, expect, it } from 'vitest';
import {
    MAX_SELECTED,
    blockedReason,
    filterScopeKey,
    letterBlockedReason,
    pageFullyChosen,
    pickablePageRows,
    sendBlockedReason,
    summarizeDelete,
    togglePageSelection,
} from './selection';
import type { SelectableRow, SelectionRights } from './selection';

function row(id: number, patch: Partial<SelectableRow> = {}): SelectableRow {
    return {
        id,
        number: `${id}/2026`,
        governorate_id: 1,
        governorate: 'محافظة أ',
        currency: 'ILS',
        currency_label: 'شيكل',
        amount: '100.00',
        status: { value: 'disbursed', label: 'تم الصرف' },
        ...patch,
    };
}

const pending = (id: number) =>
    row(id, {
        status: { value: 'pending', label: 'قيد الانتظار' },
        amount: null,
        currency: null,
        currency_label: null,
    });

const both: SelectionRights = {
    letter: true,
    delete: true,
    deleteDisbursed: true,
};
const letterOnly: SelectionRights = {
    letter: true,
    delete: false,
    deleteDisbursed: false,
};
const deleteOnly: SelectionRights = {
    letter: false,
    delete: true,
    deleteDisbursed: false,
};

describe('blockedReason', () => {
    it('lets rows of any governorate and any currency be ticked together', () => {
        const chosen = [row(1)];
        const otherGovernorate = row(2, { governorate_id: 2 });
        const otherCurrency = row(3, { currency: 'USD' });

        expect(blockedReason(otherGovernorate, chosen, both)).toBeNull();
        expect(blockedReason(otherCurrency, chosen, both)).toBeNull();
    });

    it('never blocks a ticked row, so it can be unticked', () => {
        const chosen = [row(1), row(2)];

        expect(blockedReason(row(2), chosen, both)).toBeNull();
    });

    it('stops at the most one letter or one delete takes', () => {
        const chosen = Array.from({ length: MAX_SELECTED }, (_, n) =>
            row(n + 1),
        );

        expect(MAX_SELECTED).toBe(200);
        expect(blockedReason(row(999), chosen, both)).toContain(
            String(MAX_SELECTED),
        );
    });
});

const ids = (rows: SelectableRow[]) => rows.map((item) => item.id);
const lettered = (id: number) =>
    row(id, { correspondence: { id: 1, number: '1/2026' } });

describe('who may tick what', () => {
    it('a letter-only user ticks disbursed studies without a letter', () => {
        const rows = [
            pending(1),
            row(2),
            lettered(3),
            row(4, { currency: null }),
        ];

        expect(ids(pickablePageRows(rows, [], letterOnly))).toEqual([2]);
    });

    it('a delete-only user ticks a pending study, and a paid one only with the revert permission', () => {
        const rows = [pending(1), row(2)];
        const reverting = { ...deleteOnly, deleteDisbursed: true };

        expect(ids(pickablePageRows(rows, [], deleteOnly))).toEqual([1]);
        expect(ids(pickablePageRows(rows, [], reverting))).toEqual([1, 2]);
    });

    it('a study with a letter can still be ticked to delete it', () => {
        expect(pickablePageRows([lettered(7)], [], both)).toHaveLength(1);
        expect(letterBlockedReason(lettered(7))).toContain('1/2026');
    });
});

describe('sendBlockedReason', () => {
    it('allows studies of several governorates in one currency', () => {
        const rows = [row(1), row(2, { governorate_id: 2 })];

        expect(sendBlockedReason(rows)).toBeNull();
    });

    it('blocks the letter, with a hint, for two currencies', () => {
        const rows = [row(1), row(2, { currency: 'USD' })];

        expect(sendBlockedReason(rows)).toContain('العملات');
    });

    it('blocks it for a study that is not disbursed or already has a letter', () => {
        expect(sendBlockedReason([row(1), pending(2)])).toContain('تم الصرف');
        expect(sendBlockedReason([row(1), lettered(2)])).toContain('1/2026');
    });
});

describe('select all', () => {
    it('ticks every tickable row of the page, whatever its governorate or currency', () => {
        const rows = [
            pending(9),
            row(1),
            row(2, { currency: 'USD' }),
            row(3, { governorate_id: 2 }),
        ];

        expect(ids(pickablePageRows(rows, [], both))).toEqual([9, 1, 2, 3]);
    });

    it('stops at the room that is left', () => {
        const chosen = Array.from({ length: MAX_SELECTED - 1 }, (_, n) =>
            row(n + 1000),
        );

        expect(pickablePageRows([row(1), row(2)], chosen, both)).toHaveLength(
            1,
        );
    });

    it('unticks only this page and keeps the rest', () => {
        const rows = [row(1), row(2)];
        const chosen = [row(1), row(7)];

        expect(ids(togglePageSelection(rows, chosen, false, both))).toEqual([
            7,
        ]);
        expect(ids(togglePageSelection(rows, chosen, true, both))).toEqual([
            1, 7, 2,
        ]);
    });

    it('is fully chosen once nothing more can be added', () => {
        const rows = [row(1), row(2)];

        expect(pageFullyChosen(rows, [], both)).toBe(false);
        expect(pageFullyChosen(rows, [row(1)], both)).toBe(false);
        expect(pageFullyChosen(rows, [row(1), row(2)], both)).toBe(true);
    });
});

describe('summarizeDelete', () => {
    it('counts all, counts the paid ones, and sums them per currency', () => {
        const dollars = { currency_label: 'دولار', amount: '5.00' };
        const summary = summarizeDelete([
            pending(1),
            row(2, { amount: '100.10' }),
            row(3, { amount: '200.20' }),
            row(4, { currency: 'USD', ...dollars }),
        ]);

        expect(summary.count).toBe(4);
        expect(summary.disbursed).toBe(3);
        expect(summary.totals).toEqual([
            { currency: 'شيكل', amount: '300.30' },
            { currency: 'دولار', amount: '5.00' },
        ]);
    });

    it('adds nothing for a paid study with no amount', () => {
        const summary = summarizeDelete([
            row(1, { amount: null }),
            row(2, { amount: '10.00' }),
        ]);

        const alone = summarizeDelete([row(1, { amount: null })]);

        expect(summary.totals).toEqual([{ currency: 'شيكل', amount: '10.00' }]);
        expect(alone.totals).toEqual([{ currency: 'شيكل', amount: '0.00' }]);
    });

    it('counts each letter of the paid studies once', () => {
        const letter = { id: 7, number: '7/2026' };
        const summary = summarizeDelete([
            row(1, { correspondence: letter }),
            row(2, { correspondence: letter }),
            row(3, { correspondence: { id: 8, number: '8/2026' } }),
            row(4),
        ]);

        expect(summary.letters).toBe(2);
    });

    it('has no totals when nothing is paid', () => {
        expect(summarizeDelete([pending(1)]).totals).toEqual([]);
    });
});

describe('filterScopeKey', () => {
    it('ignores the page, the size and the sort but not a filter', () => {
        const base = { status: 'disbursed', page: 1, sort: 'letter_date' };

        expect(filterScopeKey({ ...base, page: 3, dir: 'asc' })).toBe(
            filterScopeKey(base),
        );
        expect(filterScopeKey({ ...base, currency: 'ILS' })).not.toBe(
            filterScopeKey(base),
        );
    });
});
