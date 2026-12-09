import { describe, expect, it } from 'vitest';
import {
    buildAmounts,
    changesExisting,
    initialValues,
} from './monthly-payload';

const grid = [
    { key: 'g1', name: 'محافظة أ', monthly: '100.00' },
    { key: 'f2', name: 'صندوق ب', monthly: '0.00' },
];

describe('monthly payload', () => {
    it('starts from the saved amounts', () => {
        expect(initialValues(grid)).toEqual({ g1: '100.00', f2: '0.00' });
    });

    it('keys every amount by line key and sends blank as zero', () => {
        expect(buildAmounts(grid, { g1: '', f2: '50' })).toEqual({
            g1: '0',
            f2: '50',
        });
    });

    it('requires a note only when an entered amount changes', () => {
        expect(changesExisting(grid, initialValues(grid))).toBe(false);
        expect(changesExisting(grid, { g1: '100', f2: '25' })).toBe(false);
        expect(changesExisting(grid, { g1: '90', f2: '0' })).toBe(true);
    });
});
