import { describe, expect, it } from 'vitest';
import { mergeDescribedBy } from '@/lib/form-errors';

describe('mergeDescribedBy', () => {
    it('points at the error when the control describes nothing else', () => {
        expect(mergeDescribedBy(undefined, 'err')).toBe('err');
        expect(mergeDescribedBy('', 'err')).toBe('err');
    });

    it('keeps what the control already points at', () => {
        expect(mergeDescribedBy('hint', 'err')).toBe('hint err');
    });

    it('does not repeat the error id', () => {
        expect(mergeDescribedBy('err hint', 'err')).toBe('err hint');
    });
});
