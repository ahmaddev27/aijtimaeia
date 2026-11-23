import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Ticket } from '@/lib/request-scheduler';
import { createRequestScheduler } from '@/lib/request-scheduler';

beforeEach(() => vi.useFakeTimers());
afterEach(() => vi.useRealTimers());

describe('createRequestScheduler', () => {
    it('sends one request with the last value after typing stops', () => {
        const send = vi.fn();
        const scheduler = createRequestScheduler<string>(300, send);

        scheduler.schedule('ا');
        vi.advanceTimersByTime(200);
        scheduler.schedule('اح');
        vi.advanceTimersByTime(200);
        scheduler.schedule('احم');
        expect(send).not.toHaveBeenCalled();

        vi.advanceTimersByTime(300);

        expect(send).toHaveBeenCalledTimes(1);
        expect(send.mock.calls[0][0]).toBe('احم');
    });

    it('cancels the request in flight when a new one is scheduled', () => {
        const abort = vi.fn();
        const scheduler = createRequestScheduler<string>(300, () => abort);

        scheduler.schedule('أ');
        vi.advanceTimersByTime(300);
        scheduler.schedule('ب');

        expect(abort).toHaveBeenCalledTimes(1);
    });

    it('marks the older response as stale once a newer request started', () => {
        const tickets: Ticket[] = [];
        const scheduler = createRequestScheduler<string>(
            300,
            (_value, ticket) => {
                tickets.push(ticket);
            },
        );

        scheduler.schedule('أ');
        vi.advanceTimersByTime(300);
        scheduler.flush('ب');

        expect(tickets[0].isCurrent()).toBe(false);
        expect(tickets[1].isCurrent()).toBe(true);
    });

    it('sends nothing after cancel', () => {
        const send = vi.fn();
        const scheduler = createRequestScheduler<string>(300, send);

        scheduler.schedule('أ');
        scheduler.cancel();
        vi.advanceTimersByTime(1000);

        expect(send).not.toHaveBeenCalled();
    });
});
