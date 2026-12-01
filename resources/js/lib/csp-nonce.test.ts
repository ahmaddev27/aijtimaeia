// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { cspNonce } from '@/lib/csp-nonce';

afterEach(() => {
    document.head.innerHTML = '';
});

describe('cspNonce', () => {
    it('reads the nonce the server put in the meta tag', () => {
        document.head.innerHTML = '<meta name="csp-nonce" content="abc123">';

        expect(cspNonce()).toBe('abc123');
    });

    it('is undefined without the tag or with an empty one', () => {
        expect(cspNonce()).toBeUndefined();

        document.head.innerHTML = '<meta name="csp-nonce" content="">';

        expect(cspNonce()).toBeUndefined();
    });
});
