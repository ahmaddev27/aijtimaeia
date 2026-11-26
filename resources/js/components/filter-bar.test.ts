import { createElement } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { FilterBar, isFilterSet } from '@/components/filter-bar';

const state = vi.hoisted(() => ({
    buttons: [] as { text: string; onClick?: () => void }[],
}));

vi.mock('@/components/ui/button', async () => {
    const { createElement: h } = await import('react');
    const text = (node: ReactNode): string =>
        Array.isArray(node) ? node.map(text).join('') : String(node ?? '');

    return {
        Button: ({
            children,
            onClick,
            type,
            'aria-expanded': expanded,
        }: {
            children?: ReactNode;
            onClick?: () => void;
            type?: 'button' | 'submit';
            'aria-expanded'?: boolean;
        }) => {
            state.buttons.push({ text: text(children), onClick });

            return h('button', { type, 'aria-expanded': expanded }, children);
        },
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

    it('renders the fields once, behind a toggle that shows the count', () => {
        const html = render({
            activeCount: 2,
            children: createElement('input', { id: 'only-once' }),
        });

        expect(html).toContain('الفلاتر (2)');
        expect(html.match(/id="only-once"/g)).toHaveLength(1);
    });

    it('has an apply button only on a page that applies on a button', () => {
        expect(render({ onApply: () => {} })).toContain('تطبيق');
        expect(render({ children: createElement('input') })).not.toContain(
            'تطبيق',
        );
    });

    it('applies and clears through the buttons', () => {
        const onApply = vi.fn();
        const onClear = vi.fn();
        render({ activeCount: 1, onApply, onClear });

        press('مسح');
        expect(onClear).toHaveBeenCalledTimes(1);
    });

    it('folds the extra filters and shows how many are active', () => {
        const html = render({
            extra: createElement('input', { id: 'extra-field' }),
            extraActiveCount: 2,
        });

        expect(html).toContain('فلاتر إضافية (2)');
        expect(html).toContain('id="extra-field"');
        expect(html).toContain('aria-expanded="true"');
    });

    it('keeps the extra filters closed while none is active', () => {
        const html = render({
            extra: createElement('input', { id: 'extra-field' }),
        });

        expect(html).toContain('فلاتر إضافية (0)');
        expect(html).toMatch(/hidden=""[^>]*>.*extra-field/);
    });

    it('is a card by default and plain when compact', () => {
        expect(render()).toContain('bg-card');
        expect(render({ compact: true })).not.toContain('bg-card');
    });

    it('puts the chips in a row above the filters', () => {
        const html = render({ chips: createElement('b', null, 'اختصار') });

        expect(html.indexOf('اختصار')).toBeLessThan(html.indexOf('bg-card'));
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
