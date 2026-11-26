import { describe, expect, it } from 'vitest';
import type { VisibleNavGroup } from '@/lib/navigation-groups';
import {
    closedContentHeight,
    groupContentHeight,
    navigationFits,
    resolveGroupOpen,
} from '@/lib/navigation-groups';

const group = (
    id: string,
    count: number,
    collapsible = false,
): VisibleNavGroup => ({
    id,
    label: id,
    collapsible,
    items: Array.from({ length: count }, (_, i) => ({
        title: `${id}-${i}`,
    })) as VisibleNavGroup['items'],
});

describe('groupContentHeight', () => {
    it('is zero without items', () => {
        expect(groupContentHeight(group('a', 0))).toBe(0);
    });

    it('adds item rows and the gaps between them', () => {
        expect(groupContentHeight(group('a', 1))).toBe(32);
        expect(groupContentHeight(group('a', 5))).toBe(5 * 32 + 4 * 4);
    });
});

describe('closedContentHeight', () => {
    const groups = [
        group('plain', 3),
        group('reports', 2, true),
        group('admin', 5, true),
    ];

    it('counts only closed collapsible groups', () => {
        expect(closedContentHeight(groups, () => false)).toBe(68 + 144);
    });

    it('is zero when every group is open', () => {
        expect(closedContentHeight(groups, () => true)).toBe(0);
    });

    it('skips the groups that are open', () => {
        expect(closedContentHeight(groups, (id) => id === 'admin')).toBe(68);
    });
});

describe('navigationFits', () => {
    it('fits when the open navigation is not taller than the scroll area', () => {
        const measure = { available: 800, current: 500, closed: 300 };

        expect(navigationFits(measure)).toBe(true);
    });

    it('does not fit when it is taller', () => {
        const measure = { available: 799, current: 500, closed: 300 };

        expect(navigationFits(measure)).toBe(false);
    });

    it('gives the same answer whichever groups are open', () => {
        const open = { available: 800, current: 800, closed: 0 };
        const folded = { available: 800, current: 520, closed: 280 };

        expect(navigationFits(open)).toBe(navigationFits(folded));
    });
});

const base = { stored: undefined, fits: false, autoOpened: false };

describe('resolveGroupOpen', () => {
    it('opens an untouched group when the navigation fits', () => {
        expect(resolveGroupOpen({ ...base, fits: true })).toBe(true);
    });

    it('keeps an untouched group closed when it does not fit', () => {
        expect(resolveGroupOpen(base)).toBe(false);
    });

    it('lets the saved choice win over the default', () => {
        expect(resolveGroupOpen({ ...base, stored: false, fits: true })).toBe(
            false,
        );
        expect(resolveGroupOpen({ ...base, stored: true })).toBe(true);
    });

    it('always opens the group that holds the current page', () => {
        expect(
            resolveGroupOpen({ ...base, stored: false, autoOpened: true }),
        ).toBe(true);
    });
});
