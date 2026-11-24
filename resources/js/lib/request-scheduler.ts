export type Ticket = { id: number; isCurrent: () => boolean };

type Send<T> = (value: T, ticket: Ticket) => (() => void) | void;

export type RequestScheduler<T> = {
    schedule: (value: T) => void;
    flush: (value: T) => void;
    cancel: () => void;
};

/**
 * Sends the last value after `delay` ms of quiet and cancels the request still in flight, so
 * fast typing makes one request and an old response can never replace a newer one.
 * `send` may return a function that aborts its request; `ticket.isCurrent()` tells a late
 * response whether a newer request has started since.
 */
export function createRequestScheduler<T>(
    delay: number,
    send: Send<T>,
): RequestScheduler<T> {
    let timer: ReturnType<typeof setTimeout> | undefined;
    let abort: (() => void) | void;
    let latest = 0;

    const cancel = () => {
        clearTimeout(timer);
        timer = undefined;
        latest += 1;
        abort?.();
        abort = undefined;
    };

    const dispatch = (value: T) => {
        const id = latest;

        abort = send(value, { id, isCurrent: () => id === latest });
    };

    return {
        schedule: (value) => {
            cancel();
            timer = setTimeout(() => dispatch(value), delay);
        },
        flush: (value) => {
            cancel();
            dispatch(value);
        },
        cancel,
    };
}
