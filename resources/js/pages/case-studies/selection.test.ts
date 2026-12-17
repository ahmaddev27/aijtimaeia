import { describe, expect, it } from 'vitest';
import {
    MAX_SELECTED,
    blockedReason,
    filterScopeKey,
    pageFullyChosen,
    pickablePageRows,
    togglePageSelection,
} from './selection';
import type { SelectableRow } from './selection';

function row(id: number, patch: Partial<SelectableRow> = {}): SelectableRow {
    return {
        id,
        number: `${id}/2026`,
        governorate_id: 1,
        governorate: 'محافظة أ',
        currency: 'ILS',
        currency_label: 'شيكل',
        status: { value: 'disbursed', label: 'تم الصرف' },
        ...patch,
    };
}

describe('blockedReason', () => {
    it('allows anything while nothing is ticked, if the row has a scope', () => {
        expect(blockedReason(row(1), [])).toBeNull();
        expect(blockedReason(row(1, { currency: null }), [])).not.toBeNull();
    });

    it('blocks another governorate and another currency with the reason', () => {
        const chosen = [row(1)];

        const otherGovernorate = row(2, { governorate_id: 2 });
        const otherCurrency = row(3, { currency: 'USD' });

        expect(blockedReason(otherGovernorate, chosen)).toContain('محافظة');
        expect(blockedReason(otherCurrency, chosen)).toContain('عملة');
        expect(blockedReason(row(4), chosen)).toBeNull();
    });

    it('never blocks a ticked row, so it can be unticked', () => {
        const chosen = [row(1), row(2)];

        expect(blockedReason(row(2, { governorate_id: 9 }), chosen)).toBeNull();
    });

    it('stops at the most a letter takes', () => {
        const chosen = Array.from({ length: MAX_SELECTED }, (_, n) =>
            row(n + 1),
        );

        expect(blockedReason(row(999), chosen)).toContain(String(MAX_SELECTED));
    });
});

describe('select all', () => {
    const pending = row(9, {
        status: { value: 'pending', label: 'قيد الانتظار' },
    });

    it('ticks the disbursed rows of the first row scope', () => {
        const rows = [pending, row(1), row(2, { currency: 'USD' }), row(3)];

        expect(pickablePageRows(rows, []).map((r) => r.id)).toEqual([1, 3]);
    });

    it('follows the scope that is already ticked', () => {
        const rows = [
            row(1),
            row(2, { governorate_id: 2 }),
            row(3, { governorate_id: 2 }),
        ];
        const chosen = [row(2, { governorate_id: 2 })];

        expect(pickablePageRows(rows, chosen).map((r) => r.id)).toEqual([3]);
    });

    it('unticks only this page and keeps the rest', () => {
        const rows = [row(1), row(2)];
        const chosen = [row(1), row(7)];

        expect(
            togglePageSelection(rows, chosen, false).map((r) => r.id),
        ).toEqual([7]);
        expect(
            togglePageSelection(rows, chosen, true).map((r) => r.id),
        ).toEqual([1, 7, 2]);
    });

    it('is fully chosen once nothing more can be added', () => {
        const rows = [row(1), row(2)];

        expect(pageFullyChosen(rows, [])).toBe(false);
        expect(pageFullyChosen(rows, [row(1)])).toBe(false);
        expect(pageFullyChosen(rows, [row(1), row(2)])).toBe(true);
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

describe('a row that already has a letter', () => {
    const lettered = row(7, { correspondence: { id: 8, number: '8/2026' } });

    it('cannot be ticked, and says why', () => {
        expect(blockedReason(lettered, [])).toContain('8/2026');
    });

    it('is skipped by select-all', () => {
        const rows = [lettered, row(1), row(2)];

        expect(pickablePageRows(rows, []).map((item) => item.id)).toEqual([
            1, 2,
        ]);
    });
});
