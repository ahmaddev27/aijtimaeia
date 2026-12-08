// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import '@/test/dom';
import { useUnsavedChanges } from './use-unsaved-changes';

const inertia = vi.hoisted(() => ({
    handler: null as null | ((event: unknown) => void),
    visit: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        visit: inertia.visit,
        on: (_name: string, handler: (event: unknown) => void) => {
            inertia.handler = handler;

            return () => {
                inertia.handler = null;
            };
        },
    },
}));

const confirmSpy = vi.spyOn(window, 'confirm');

function Form({ dirty }: { dirty: boolean }) {
    useUnsavedChanges(dirty);

    return null;
}

function mount(dirty: boolean) {
    render(
        <ConfirmProvider>
            <Form dirty={dirty} />
        </ConfirmProvider>,
    );
}

/** What Inertia hands the `before` listener: the pending visit and a way to cancel it. */
function startVisit(path = '/persons', prefetch = false) {
    const event = {
        detail: {
            visit: {
                url: new URL(path, window.location.origin),
                method: 'get',
                data: { q: 'x' },
                replace: false,
                preserveScroll: true,
                prefetch,
                completed: false,
            },
        },
        preventDefault: vi.fn(),
    };

    act(() => inertia.handler?.(event));

    return event;
}

beforeEach(() => {
    inertia.visit.mockReset();
    confirmSpy.mockClear();
});
afterEach(cleanup);

describe('useUnsavedChanges', () => {
    it('cancels the visit and opens the in-app modal, never window.confirm', () => {
        mount(true);
        const event = startVisit();

        expect(event.preventDefault).toHaveBeenCalledTimes(1);
        expect(screen.getByRole('alertdialog')).toBeTruthy();
        expect(confirmSpy).not.toHaveBeenCalled();
    });

    it('stays on the page when the user chooses to stay', async () => {
        mount(true);
        startVisit();
        fireEvent.click(
            screen.getByRole('button', { name: 'البقاء في الصفحة' }),
        );
        await act(async () => {});

        expect(inertia.visit).not.toHaveBeenCalled();
    });

    it('sends the same visit once when the user leaves', async () => {
        mount(true);
        const { detail } = startVisit();
        fireEvent.click(screen.getByRole('button', { name: 'مغادرة دون حفظ' }));
        await act(async () => {});

        expect(inertia.visit).toHaveBeenCalledTimes(1);
        const [url, options] = inertia.visit.mock.calls[0];
        expect(url).toBe(detail.visit.url);
        expect(options).toMatchObject({
            method: 'get',
            data: { q: 'x' },
            preserveScroll: true,
        });
        expect(options).not.toHaveProperty('url');
    });

    it('does not guard a clean form', () => {
        mount(false);

        expect(inertia.handler).toBeNull();
    });

    it('lets a visit to the same page through', () => {
        mount(true);
        const event = startVisit(window.location.pathname);

        expect(event.preventDefault).not.toHaveBeenCalled();
        expect(screen.queryByRole('alertdialog')).toBeNull();
    });

    it('lets a hover prefetch through without asking, then asks on the click', async () => {
        mount(true);
        const prefetch = startVisit('/persons', true);

        expect(prefetch.preventDefault).not.toHaveBeenCalled();
        expect(screen.queryByRole('alertdialog')).toBeNull();

        startVisit('/persons');
        fireEvent.click(screen.getByRole('button', { name: 'مغادرة دون حفظ' }));
        await act(async () => {});

        expect(inertia.visit).toHaveBeenCalledTimes(1);
        expect(inertia.visit.mock.calls[0][1]).toMatchObject({
            prefetch: false,
        });
    });

    it('does not resend the visit when the form is clean again before the answer', async () => {
        const view = render(
            <ConfirmProvider>
                <Form dirty />
            </ConfirmProvider>,
        );
        startVisit();
        view.rerender(
            <ConfirmProvider>
                <Form dirty={false} />
            </ConfirmProvider>,
        );
        fireEvent.click(screen.getByRole('button', { name: 'مغادرة دون حفظ' }));
        await act(async () => {});

        expect(inertia.visit).not.toHaveBeenCalled();
    });

    it('drops Inertia bookkeeping fields when it resends the visit', async () => {
        mount(true);
        const { detail } = startVisit();
        Object.assign(detail.visit, {
            cancelToken: {},
            cancelled: true,
            interrupted: true,
        });
        fireEvent.click(screen.getByRole('button', { name: 'مغادرة دون حفظ' }));
        await act(async () => {});

        const options = inertia.visit.mock.calls[0][1];

        for (const field of [
            'cancelToken',
            'completed',
            'cancelled',
            'interrupted',
        ]) {
            expect(options).not.toHaveProperty(field);
        }
    });
});
