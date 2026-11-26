// @vitest-environment jsdom
import { act, renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { useDialogExit } from '@/hooks/use-dialog-exit';

describe('useDialogExit', () => {
    it('keeps the last value after closing so the exit can play', () => {
        const { result, rerender } = renderHook(
            ({ input }: { input: string | null }) => useDialogExit(input),
            { initialProps: { input: null as string | null } },
        );
        expect(result.current).toMatchObject({ value: null, open: false });

        rerender({ input: 'a' });
        expect(result.current).toMatchObject({ value: 'a', open: true });

        rerender({ input: null });
        expect(result.current).toMatchObject({ value: 'a', open: false });
    });

    it('starts a new session on every opening, not on closing', () => {
        const { result, rerender } = renderHook(
            ({ input }: { input: string | null }) => useDialogExit(input),
            { initialProps: { input: 'a' as string | null } },
        );
        const first = result.current.session;

        act(() => rerender({ input: null }));
        expect(result.current.session).toBe(first);

        act(() => rerender({ input: 'a' }));
        expect(result.current.session).toBe(first + 1);
    });
});
