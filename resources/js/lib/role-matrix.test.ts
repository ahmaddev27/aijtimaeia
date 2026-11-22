import { describe, expect, it } from 'vitest';
import { changedRoles, toggleSelection } from '@/lib/role-matrix';

describe('toggleSelection', () => {
    it('adds and removes a permission without touching other roles', () => {
        const start = { 1: ['a'], 2: ['b'] };
        const added = toggleSelection(start, 1, 'c', true);

        expect(added).toEqual({ 1: ['a', 'c'], 2: ['b'] });
        expect(toggleSelection(added, 1, 'a', false)).toEqual({
            1: ['c'],
            2: ['b'],
        });
    });

    it('does not duplicate an already granted permission', () => {
        expect(toggleSelection({ 1: ['a'] }, 1, 'a', true)).toEqual({
            1: ['a'],
        });
    });
});

describe('changedRoles', () => {
    it('returns only roles that differ, ignoring order', () => {
        const saved = { 1: ['a', 'b'], 2: ['c'] };
        const draft = { 1: ['b', 'a'], 2: ['c', 'd'] };

        expect(changedRoles(saved, draft)).toEqual({ 2: ['c', 'd'] });
    });

    it('returns nothing when the draft equals the saved state', () => {
        expect(changedRoles({ 1: ['a'] }, { 1: ['a'] })).toEqual({});
    });
});
