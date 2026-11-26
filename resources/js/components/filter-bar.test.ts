import { createElement } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { FilterBar, isFilterSet } from '@/components/filter-bar';

const state = vi.hoisted(() => ({
    mobile: false,
    buttons: [] as { text: string; onClick?: () => void }[],
}));

vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => state.mobile }));

vi.mock('@/components/ui/button', async () => {
    const { createElement: h } = await import('react');
    const text = (node: ReactNode): string =>
        Array.isArray(node) ? node.map(text).join('') : String(node ?? '');

    return {
        Button: ({
            children,
            onClick,
            type,
        }: {
            children?: ReactNode;
            onClick?: () => void;
            type?: 'button' | 'submit';
        }) => {
            state.buttons.push({ text: text(children), onClick });

            return h('button', { type }, children);
        },
    };
});

vi.mock('@/components/ui/sheet', async () => {
    const { createElement: h } = await import('react');
    const box =
        (tag: string) =>
        ({ children }: { children?: ReactNode }) =>
            h(tag, null, children);

    return {
        Sheet: box('div'),
        SheetTrigger: box('div'),
        SheetContent: box('section'),
        SheetHeader: box('header'),
        SheetFooter: box('footer'),
        SheetTitle: box('h2'),
        SheetDescription: box('p'),
    };
});

type Props = Partial<ComponentProps<typeof FilterBar>>;

const render = (props: Props = {}) =>
    renderToStaticMarkup(
        createElement(FilterBar, {
            activeCount: 0,
            onClear: () => {},
            ...props,
        }),
    );

const press = (label: string) =>
    state.buttons.find((button) => button.text.includes(label))?.onClick?.();

describe('FilterBar', () => {
    beforeEach(() => {
        state.mobile = false;
        state.buttons = [];
    });

    it('shows no count and no clear button without an active filter', () => {
        const html = render();

        expect(html).not.toContain('الفلاتر المفعّلة');
        expect(html).not.toContain('مسح الفلاتر');
    });

    it('shows the active count and a clear button that clears', () => {
        const onClear = vi.fn();
        const html = render({ activeCount: 3, onClear });

        expect(html).toContain('الفلاتر المفعّلة: 3');
        expect(html).toContain('مسح الفلاتر');

        press('مسح الفلاتر');
        expect(onClear).toHaveBeenCalledTimes(1);
    });

    it('folds into a sheet on a phone and shows the count on its trigger', () => {
        state.mobile = true;
        const html = render({ activeCount: 2, onApply: () => {} });

        expect(html).toContain('الفلاتر (2)');
        expect(html).toContain('تطبيق');
    });

    it('applies and clears from the mobile sheet', () => {
        state.mobile = true;
        const onApply = vi.fn();
        const onClear = vi.fn();
        render({ activeCount: 1, onApply, onClear });

        press('تطبيق');
        expect(onApply).toHaveBeenCalledTimes(1);

        press('مسح');
        expect(onClear).toHaveBeenCalledTimes(1);
    });
});

describe('isFilterSet', () => {
    it('is false for no value and for a draft that picked «الكل»', () => {
        expect(isFilterSet(undefined)).toBe(false);
        expect(isFilterSet(null)).toBe(false);
        expect(isFilterSet('')).toBe(false);
    });

    it('is true for a chosen value, including zero', () => {
        expect(isFilterSet('open')).toBe(true);
        expect(isFilterSet(0)).toBe(true);
    });
});
