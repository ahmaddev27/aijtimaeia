import { describe, expect, it } from 'vitest';
import { lineFields, lineOptions, lineValueOf } from './budget-line';

const budget = {
    remaining: [],
    governorates: [{ id: 3, name: 'محافظة أخرى', remaining: [] }],
    funds: [{ id: 3, name: 'صندوق تجريبي', remaining: [] }],
    warning: null,
};

describe('budget line values', () => {
    it('keeps a governorate and a fund with the same id apart', () => {
        expect(lineOptions(budget).map((option) => option.value)).toEqual([
            'g3',
            'f3',
        ]);
        expect(lineFields('g3')).toEqual({
            budget_fund_id: null,
            budget_governorate_id: 3,
        });
        expect(lineFields('f3')).toEqual({
            budget_fund_id: 3,
            budget_governorate_id: null,
        });
    });

    it('sends neither field for the own governorate', () => {
        expect(lineFields('')).toEqual({
            budget_fund_id: null,
            budget_governorate_id: null,
        });
    });

    it('offers a saved line again only while it is in the list', () => {
        expect(lineValueOf(budget, { budget_governorate_id: 3 })).toBe('g3');
        expect(lineValueOf(budget, { budget_fund_id: 3 })).toBe('f3');
        expect(lineValueOf(budget, { budget_governorate_id: 9 })).toBe('');
        expect(lineValueOf(budget, {})).toBe('');
    });
});
