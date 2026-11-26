import { describe, expect, it } from 'vitest';
import type { VisibleNavGroup } from '@/lib/navigation-groups';
import {
    fullNavigationHeight,
    resolveGroupOpen,
} from '@/lib/navigation-groups';

const group = (
    id: string,
    count: number,
    label: string | null,
    collapsible = false,
): VisibleNavGroup => ({
    id,
    label,
    collapsible,
    items: Array.from({ length: count }, (_, i) => ({
        title: `${id}-${i}`,
    })) as VisibleNavGroup['items'],
});

describe('fullNavigationHeight', () => {
    it('is zero without groups', () => {
        expect(fullNavigationHeight([])).toBe(0);
    });

    it('adds items, headings, padding, separators and the sidebar chrome', () => {
        // home: 8 + 0 + 32 = 40; admin: 8 + 36 + (2 * 32 + 4) = 112; separator 9; chrome 160
        const groups = [group('home', 1, null), group('admin', 2, 'x', true)];

        expect(fullNavigationHeight(groups)).toBe(160 + 9 + 40 + 112);
    });

    it('grows with every extra item', () => {
        const small = [group('a', 2, 'x', true)];
        const big = [group('a', 3, 'x', true)];

        expect(fullNavigationHeight(big) - fullNavigationHeight(small)).toBe(
            36,
        );
    });
});

describe('resolveGroupOpen', () => {
    it('opens an untouched group when the navigation fits', () => {
        expect(
            resolveGroupOpen({
                stored: undefined,
                fits: true,
                autoOpened: false,
            }),
        ).toBe(true);
    });

    it('keeps an untouched group closed on a short viewport', () => {
        expect(
            resolveGroupOpen({
                stored: undefined,
                fits: false,
                autoOpened: false,
            }),
        ).toBe(false);
    });

    it('lets the saved choice win over the viewport default', () => {
        expect(
            resolveGroupOpen({ stored: false, fits: true, autoOpened: false }),
        ).toBe(false);
        expect(
            resolveGroupOpen({ stored: true, fits: false, autoOpened: false }),
        ).toBe(true);
    });

    it('always opens the group that holds the current page', () => {
        expect(
            resolveGroupOpen({
                stored: undefined,
                fits: false,
                autoOpened: true,
            }),
        ).toBe(true);
        expect(
            resolveGroupOpen({ stored: false, fits: false, autoOpened: true }),
        ).toBe(true);
    });
});
