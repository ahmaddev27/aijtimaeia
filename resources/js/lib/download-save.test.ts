// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { REVOKE_DELAY_MS, saveBlob } from '@/lib/download';

describe('saveBlob', () => {
    const create = vi.fn(() => 'blob:fake');
    const revoke = vi.fn();

    beforeEach(() => {
        vi.useFakeTimers();
        vi.stubGlobal('URL', {
            createObjectURL: create,
            revokeObjectURL: revoke,
        });
        vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(
            () => undefined,
        );
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        create.mockClear();
        revoke.mockClear();
    });

    it('keeps the object URL alive for iOS Safari, then frees it', () => {
        saveBlob(new Blob(['x']), 'file.pdf');

        expect(create).toHaveBeenCalledTimes(1);
        vi.advanceTimersByTime(0);
        expect(revoke).not.toHaveBeenCalled();
        vi.advanceTimersByTime(REVOKE_DELAY_MS - 1);
        expect(revoke).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(revoke).toHaveBeenCalledTimes(1);
        expect(revoke).toHaveBeenCalledWith('blob:fake');
    });

    it('waits at least half a minute', () => {
        expect(REVOKE_DELAY_MS).toBeGreaterThanOrEqual(30_000);
    });
});
