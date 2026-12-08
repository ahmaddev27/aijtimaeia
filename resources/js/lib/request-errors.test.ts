import { describe, expect, it } from 'vitest';
import {
    FORBIDDEN_MESSAGE,
    responseErrorMessage,
    SERVER_ERROR_MESSAGE,
    shouldWarnBeforeLeaving,
} from '@/lib/request-errors';

const visit = (method: string, pathname: string) => ({
    method,
    url: { pathname },
});

describe('responseErrorMessage', () => {
    it('names a missing permission and treats the rest as a server error', () => {
        expect(responseErrorMessage(403)).toBe(FORBIDDEN_MESSAGE);
        expect(responseErrorMessage(500)).toBe(SERVER_ERROR_MESSAGE);
        expect(responseErrorMessage(503)).toBe(SERVER_ERROR_MESSAGE);
    });
});

describe('shouldWarnBeforeLeaving', () => {
    it('warns when a dirty form navigates to another page', () => {
        const warn = shouldWarnBeforeLeaving(true, visit('get', '/a'), '/b');

        expect(warn).toBe(true);
    });

    it('does not warn for a clean form, a save, or the same page', () => {
        const warn = (dirty: boolean, method: string, path: string) =>
            shouldWarnBeforeLeaving(dirty, visit(method, path), '/b');

        expect(warn(false, 'get', '/a')).toBe(false);
        expect(warn(true, 'post', '/a')).toBe(false);
        expect(warn(true, 'get', '/b')).toBe(false);
    });

    it('does not warn for a hover prefetch of another page', () => {
        const prefetch = { ...visit('get', '/a'), prefetch: true };

        expect(shouldWarnBeforeLeaving(true, prefetch, '/b')).toBe(false);
    });
});
