// @vitest-environment jsdom
import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { THROTTLED_MESSAGE } from '@/lib/request-errors';
import { ThrottleNotice } from './throttle-notice';

type Handler = (event: { detail: { response: { status: number } } }) => void;

const handlers = vi.hoisted(() => ({ current: {} as Record<string, Handler> }));

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, handler: Handler) => {
            handlers.current[name] = handler;

            return () => {};
        },
    },
}));

const respond = (status: number) =>
    act(() =>
        handlers.current.httpException({ detail: { response: { status } } }),
    );

describe('the throttle notice', () => {
    afterEach(cleanup);

    it('shows the Arabic message when the link answers 429 and clears it on the next attempt', () => {
        render(<ThrottleNotice />);

        expect(screen.queryByRole('alert')).toBeNull();

        respond(429);
        expect(screen.getByRole('alert').textContent).toBe(THROTTLED_MESSAGE);

        act(() => handlers.current.start({ detail: { response: { status: 0 } } }));
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('stays silent for other failures', () => {
        render(<ThrottleNotice />);

        respond(500);

        expect(screen.queryByRole('alert')).toBeNull();
    });
});
