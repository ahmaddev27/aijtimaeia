// @vitest-environment jsdom
import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { usePersonSearch } from '@/hooks/use-person-search';
import { DEBOUNCE_MS } from '@/lib/persons';
import type { SearchState } from '@/lib/persons';
import { inertia, resetInertia } from '@/test/inertia';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

const state = (q: string): SearchState => ({
    q,
    filters: {},
    sort: 'full_name',
    dir: 'asc',
    page: 1,
    perPage: 25,
});

type Options = {
    onStart: () => void;
    onFinish: () => void;
    onCancelToken: (token: { cancel: () => void }) => void;
};

beforeEach(() => {
    resetInertia();
    vi.useFakeTimers();
});
afterEach(() => vi.useRealTimers());

describe('usePersonSearch', () => {
    it('shows the loading skeleton as soon as a digit is typed, before the pause ends', () => {
        const { result } = renderHook(() => usePersonSearch());

        act(() => result.current.typed(state('123')));

        expect(result.current.loading).toBe(true);
        expect(inertia.router.get).not.toHaveBeenCalled();
    });

    it('sends one request after the pause and stops loading when it finishes', () => {
        const { result } = renderHook(() => usePersonSearch());

        act(() => result.current.typed(state('123')));
        act(() => result.current.typed(state('1234')));
        act(() => {
            vi.advanceTimersByTime(DEBOUNCE_MS);
        });

        expect(inertia.router.get).toHaveBeenCalledTimes(1);
        const options = inertia.router.get.mock.calls[0][2] as Options;
        act(() => options.onFinish());
        expect(result.current.loading).toBe(false);
    });

    it('keeps loading when an older request finishes after a newer text was typed', () => {
        const { result } = renderHook(() => usePersonSearch());

        act(() => result.current.typed(state('123')));
        act(() => {
            vi.advanceTimersByTime(DEBOUNCE_MS);
        });
        const first = inertia.router.get.mock.calls[0][2] as Options;
        act(() => result.current.typed(state('1234')));
        act(() => first.onFinish());

        expect(result.current.loading).toBe(true);
    });
});
