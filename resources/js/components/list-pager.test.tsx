// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ListPager } from '@/components/list-pager';
import '@/test/dom';

afterEach(cleanup);

function setup(page: number, lastPage: number) {
    const onPage = vi.fn();

    render(
        <ListPager
            noun="الدراسات"
            total={42}
            page={page}
            lastPage={lastPage}
            onPage={onPage}
        />,
    );

    return onPage;
}

describe('ListPager', () => {
    it('goes to the next page and to the previous page', () => {
        const onPage = setup(2, 5);

        fireEvent.click(screen.getByRole('button', { name: /التالي/ }));
        fireEvent.click(screen.getByRole('button', { name: /السابق/ }));

        expect(onPage).toHaveBeenNthCalledWith(1, 3);
        expect(onPage).toHaveBeenNthCalledWith(2, 1);
    });

    it('disables the previous button on the first page', () => {
        const onPage = setup(1, 5);
        const previous = screen.getByRole('button', { name: /السابق/ });

        expect((previous as HTMLButtonElement).disabled).toBe(true);
        fireEvent.click(previous);
        expect(onPage).not.toHaveBeenCalled();
    });

    it('disables the next button on the last page', () => {
        setup(5, 5);

        const next = screen.getByRole('button', { name: /التالي/ });

        expect((next as HTMLButtonElement).disabled).toBe(true);
    });

    it('shows what it counts and where the reader is', () => {
        setup(2, 5);

        expect(screen.getByText(/عدد الدراسات/)).toBeTruthy();
        expect(screen.getByText('2 / 5')).toBeTruthy();
    });
});
