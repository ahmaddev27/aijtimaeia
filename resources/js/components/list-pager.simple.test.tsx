// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { LinkPager, PrevNextPager } from '@/components/list-pager';
import '@/test/dom';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

afterEach(cleanup);

describe('PrevNextPager', () => {
    it('moves one page at a time and stops at the ends', () => {
        const onPage = vi.fn();

        render(<PrevNextPager page={2} hasMore={false} onPage={onPage} />);
        fireEvent.click(screen.getByRole('button', { name: /السابق/ }));

        expect(onPage).toHaveBeenCalledWith(1);
        expect(
            (
                screen.getByRole('button', {
                    name: /التالي/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });
});

describe('LinkPager', () => {
    it('links to the first and the last link of Laravel, and hides when there are none', () => {
        const { container } = render(
            <LinkPager
                links={[
                    { url: '/x?page=1' },
                    { url: null },
                    { url: '/x?page=3' },
                ]}
            />,
        );

        expect(
            screen.getByRole('link', { name: /السابق/ }).getAttribute('href'),
        ).toBe('/x?page=1');
        expect(
            screen.getByRole('link', { name: /التالي/ }).getAttribute('href'),
        ).toBe('/x?page=3');

        cleanup();
        const empty = render(
            <LinkPager links={[{ url: null }, { url: null }]} />,
        );

        expect(empty.container.innerHTML).toBe('');
        expect(container).toBeTruthy();
    });
});
