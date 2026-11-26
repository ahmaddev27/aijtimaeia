import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import { PageTabs, nextTabIndex } from '@/components/page-tabs';

vi.mock('@inertiajs/react', async () => {
    const { createElement: h } = await import('react');

    return {
        Link: ({
            href,
            children,
            className,
            ...rest
        }: Record<string, unknown> & { children?: React.ReactNode }) =>
            h(
                'a',
                {
                    href: String(href),
                    className,
                    'aria-current': rest['aria-current'],
                },
                children,
            ),
    };
});

const tabs = [
    { key: 'data', label: 'البيانات' },
    { key: 'roles', label: 'الأدوار', count: 3 },
    { key: 'history', label: 'السجل' },
];

describe('nextTabIndex', () => {
    it('moves with the left arrow in RTL', () => {
        expect(nextTabIndex(0, 3, 'ArrowLeft', true)).toBe(1);
        expect(nextTabIndex(1, 3, 'ArrowRight', true)).toBe(0);
    });

    it('moves with the right arrow in LTR', () => {
        expect(nextTabIndex(0, 3, 'ArrowRight', false)).toBe(1);
    });

    it('wraps around at both ends', () => {
        expect(nextTabIndex(2, 3, 'ArrowLeft', true)).toBe(0);
        expect(nextTabIndex(0, 3, 'ArrowRight', true)).toBe(2);
    });

    it('jumps with Home and End and ignores other keys', () => {
        expect(nextTabIndex(1, 3, 'Home', true)).toBe(0);
        expect(nextTabIndex(1, 3, 'End', true)).toBe(2);
        expect(nextTabIndex(1, 3, 'a', true)).toBe(1);
    });
});

describe('PageTabs', () => {
    it('renders a tablist with one selected tab and a roving tabindex', () => {
        const html = renderToStaticMarkup(
            createElement(PageTabs, {
                tabs,
                active: 'roles',
                label: 'التبويبات',
                idPrefix: 'p',
            }),
        );

        expect(html).toContain('role="tablist"');
        expect(html.match(/aria-selected="true"/g)).toHaveLength(1);
        expect(html.match(/tabindex="-1"/g)).toHaveLength(2);
        expect(html).toContain('aria-controls="p-panel-roles"');
    });

    it('shows the count badge only when a count is given', () => {
        const html = renderToStaticMarkup(
            createElement(PageTabs, { tabs, active: 'data', label: 'x' }),
        );

        expect(html).toContain('>3<');
        expect(html.match(/rounded-full/g)).toHaveLength(1);
    });

    it('renders links with aria-current for tabs that have an href', () => {
        const linked = tabs.map((tab) => ({ ...tab, href: `/t/${tab.key}` }));
        const html = renderToStaticMarkup(
            createElement(PageTabs, {
                tabs: linked,
                active: 'data',
                label: 'x',
            }),
        );

        expect(html).toContain('<nav');
        expect(html).toContain('href="/t/roles"');
        expect(html.match(/aria-current="page"/g)).toHaveLength(1);
    });

    it('shows the error dot with its label only on an invalid tab', () => {
        const flagged = tabs.map((tab) => ({
            ...tab,
            invalid: tab.key === 'roles',
        }));
        const html = renderToStaticMarkup(
            createElement(PageTabs, { tabs: flagged, active: 'data', label: 'x' }),
        );

        expect(html.match(/aria-label="يحتوي على أخطاء"/g)).toHaveLength(1);
    });
});
