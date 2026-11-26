import { describe, expect, it } from 'vitest';
import {
    isInvertedRange,
    nextVisibleCount,
    opensInNewTab,
    shouldIgnoreRowClick,
} from '@/lib/list-rules';

const plain = {
    button: 0,
    shiftKey: false,
    onInteractive: false,
    hasSelection: false,
};

describe('isInvertedRange', () => {
    it('flags a start after the end', () => {
        expect(isInvertedRange('2026-05-02', '2026-05-01')).toBe(true);
    });

    it('accepts equal, ordered, and half-empty ranges', () => {
        expect(isInvertedRange('2026-05-01', '2026-05-01')).toBe(false);
        expect(isInvertedRange('2026-05-01', '2026-05-02')).toBe(false);
        expect(isInvertedRange('', '2026-05-01')).toBe(false);
        expect(isInvertedRange('2026-05-01', '')).toBe(false);
    });
});

describe('shouldIgnoreRowClick', () => {
    it('opens on a plain primary click', () => {
        expect(shouldIgnoreRowClick(plain)).toBe(false);
    });

    it.each([
        { button: 1 },
        { button: 2 },
        { shiftKey: true },
        { onInteractive: true },
        { hasSelection: true },
    ])('ignores %o', (change) => {
        expect(shouldIgnoreRowClick({ ...plain, ...change })).toBe(true);
    });
});

describe('opensInNewTab', () => {
    it('opens on the middle button outside links and buttons', () => {
        expect(opensInNewTab({ ...plain, button: 1 })).toBe(true);
        expect(
            opensInNewTab({ ...plain, button: 1, onInteractive: true }),
        ).toBe(false);
        expect(opensInNewTab(plain)).toBe(false);
    });
});

describe('nextVisibleCount', () => {
    it('adds a step and stops at the total', () => {
        expect(nextVisibleCount(15, 15, 50)).toBe(30);
        expect(nextVisibleCount(45, 15, 50)).toBe(50);
    });
});
