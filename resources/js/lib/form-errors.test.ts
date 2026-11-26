import { describe, expect, it } from 'vitest';
import { linkErrorToControl } from '@/lib/form-errors';

function fakeControl(initial: Record<string, string> = {}) {
    const attrs = new Map(Object.entries(initial));

    return {
        attrs,
        getAttribute: (name: string) => attrs.get(name) ?? null,
        setAttribute: (name: string, value: string) =>
            void attrs.set(name, value),
        removeAttribute: (name: string) => void attrs.delete(name),
        hasAttribute: (name: string) => attrs.has(name),
    };
}

describe('linkErrorToControl', () => {
    it('marks the control invalid and points it at the error', () => {
        const control = fakeControl();

        linkErrorToControl(control, 'err');

        expect(control.attrs.get('aria-invalid')).toBe('true');
        expect(control.attrs.get('aria-describedby')).toBe('err');
    });

    it('keeps an existing description and restores everything on undo', () => {
        const control = fakeControl({ 'aria-describedby': 'hint' });
        const undo = linkErrorToControl(control, 'err');

        expect(control.attrs.get('aria-describedby')).toBe('hint err');

        undo();

        expect(control.attrs.get('aria-describedby')).toBe('hint');
        expect(control.attrs.has('aria-invalid')).toBe(false);
    });

    it('leaves an invalid state the control set itself', () => {
        const control = fakeControl({ 'aria-invalid': 'true' });

        linkErrorToControl(control, 'err')();

        expect(control.attrs.get('aria-invalid')).toBe('true');
    });
});
