import { Home } from 'lucide-react';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MobileTabBar } from '@/components/mobile-tab-bar';
import type { VisibleNavItem } from '@/lib/navigation';

const state = vi.hoisted(() => ({
    items: [] as unknown[],
    currentUrl: '/item-1',
}));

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
                { href: String(href), className, 'aria-current': rest['aria-current'] },
                children,
            ),
    };
});
vi.mock('@/hooks/use-visible-nav', () => ({
    useVisibleNav: () => state.items,
}));
vi.mock('@/hooks/use-current-url', () => ({
    useCurrentUrl: () => ({ currentUrl: state.currentUrl }),
}));

const makeItems = (count: number): VisibleNavItem[] =>
    Array.from({ length: count }, (_, index) => ({
        title: `قسم ${index + 1}`,
        href: `/item-${index + 1}`,
        icon: Home,
    }));

const render = () => renderToStaticMarkup(createElement(MobileTabBar));
const links = (html: string) => html.match(/<a /g)?.length ?? 0;

describe('MobileTabBar', () => {
    beforeEach(() => {
        state.currentUrl = '/item-1';
    });

    it('shows every item when there are five or fewer', () => {
        state.items = makeItems(5);
        const html = render();

        expect(links(html)).toBe(5);
        expect(html).not.toContain('المزيد');
    });

    it('shows four items plus a "more" button from six items on', () => {
        state.items = makeItems(6);
        const html = render();

        expect(links(html)).toBe(4);
        expect(html).toContain('المزيد');
        expect(html).not.toContain('قسم 5');
    });

    it('marks the current tab with aria-current', () => {
        state.items = makeItems(6);

        expect(render()).toContain('aria-current="page"');
    });

    it('marks "more" as current when the active item is hidden', () => {
        state.items = makeItems(8);
        state.currentUrl = '/item-7';
        const html = render();
        const more = html.slice(html.indexOf('<button'));

        expect(more).toContain('aria-current="page"');
        expect(html.slice(0, html.indexOf('<button'))).not.toContain(
            'aria-current="page"',
        );
    });

    it('keeps "more" inactive when the active item is visible', () => {
        state.items = makeItems(8);
        const html = render();
        const more = html.slice(html.indexOf('<button'));

        expect(more).not.toContain('aria-current');
    });

    it('gives every tab a 44px minimum touch target', () => {
        state.items = makeItems(6);

        expect(render()).toContain('min-h-14');
    });

    it('shows the short title on a tab and keeps the full one elsewhere', () => {
        state.items = [
            {
                title: 'الاعتماد والصرف',
                shortTitle: 'الصرف',
                href: '/item-1',
                icon: Home,
            },
            ...makeItems(6).slice(1),
        ];
        const html = render();

        expect(html).toContain('الصرف');
        expect(html).not.toContain('الاعتماد والصرف');
    });

    it('lights only the longest matching tab', () => {
        state.items = [
            { title: 'الصرف', href: '/disbursements', icon: Home },
            { title: 'الانتظار', href: '/disbursements/pending', icon: Home },
        ];
        state.currentUrl = '/disbursements/pending';
        const html = render();

        const [, first, second] = html.split('<a ');

        expect(first).not.toContain('aria-current');
        expect(second).toContain('aria-current="page"');
    });

    it('marks the active icon with a soft accent pill', () => {
        state.items = makeItems(3);

        expect(render()).toContain('bg-primary/10');
    });
});
