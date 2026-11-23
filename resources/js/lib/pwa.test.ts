import { describe, expect, it } from 'vitest';
import { isIosDevice } from './pwa';

describe('isIosDevice', () => {
    it('detects iPhone and iPad user agents', () => {
        expect(isIosDevice('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)')).toBe(
            true,
        );
        expect(isIosDevice('Mozilla/5.0 (iPad; CPU OS 17_0)')).toBe(true);
    });

    it('detects iPadOS that reports a Mac user agent with touch', () => {
        expect(isIosDevice('Mozilla/5.0 (Macintosh; Intel Mac OS X)', 5)).toBe(
            true,
        );
    });

    it('ignores desktop and Android', () => {
        expect(isIosDevice('Mozilla/5.0 (Macintosh; Intel Mac OS X)', 0)).toBe(
            false,
        );
        expect(isIosDevice('Mozilla/5.0 (Linux; Android 14)')).toBe(false);
    });
});
