import { describe, expect, it } from 'vitest';
// @ts-expect-error plain ESM script without type declarations
import { findUnguardedSubmitButtons } from './check-loading-buttons.mjs';

const lines = (source: string): number[] =>
    findUnguardedSubmitButtons(source).map((hit: { line: number }) => hit.line);

describe('findUnguardedSubmitButtons', () => {
    it('rejects a submit button without a busy state', () => {
        expect(lines('<Button type="submit">حفظ</Button>')).toEqual([1]);
    });

    it('accepts loading or disabled', () => {
        expect(lines('<Button type="submit" loading={processing}>x</Button>')).toEqual([]);
        expect(lines('<Button type="submit" disabled={busy}>x</Button>')).toEqual([]);
    });

    it('ignores buttons that are not submit buttons', () => {
        expect(lines('<Button type="button" onClick={() => go()}>x</Button>')).toEqual([]);
    });

    it('reads a multi-line tag with arrow functions and reports its line', () => {
        const source = [
            '<div>',
            '<Button',
            '    type="submit"',
            '    onClick={() => a > b}',
            '>',
            '    x',
            '</Button>',
            '</div>',
        ].join('\n');

        expect(lines(source)).toEqual([2]);
    });

    it('does not take a later disabled prop of another button', () => {
        const source = '<Button type="submit">a</Button><Button disabled>b</Button>';

        expect(lines(source)).toEqual([1]);
    });
});
