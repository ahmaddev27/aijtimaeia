import { describe, expect, it } from 'vitest';
// @ts-expect-error plain ESM script without type declarations
import { findPhysicalClasses } from './check-rtl-classes.mjs';

const tokens = (source: string): string[] =>
    findPhysicalClasses(source).map((hit: { token: string }) => hit.token);

describe('findPhysicalClasses', () => {
    it.each([
        'ml-2', 'mr-2', 'pl-4', 'pr-4', 'left-0', 'right-0', '-ml-1',
        'scroll-ml-2', 'scroll-pr-2', 'border-l', 'border-r-2', 'rounded-l-md',
        'rounded-tr', 'rounded-bl-lg', 'text-left', 'text-right', 'float-left', 'clear-right',
    ])('rejects the physical class %s', (cls) => {
        expect(tokens(`<div className="flex ${cls}" />`)).toEqual([cls]);
    });

    it('rejects a physical class behind variants and the important marker', () => {
        expect(tokens('md:hover:ml-2 !pr-1 data-[side=left]:text-left')).toEqual([
            'md:hover:ml-2', '!pr-1', 'data-[side=left]:text-left',
        ]);
    });

    it.each([
        'ms-2', 'me-2', 'ps-4', 'pe-4', 'start-0', 'end-0', 'border-s', 'border-e-2',
        'rounded-s-md', 'rounded-ee', 'text-start', 'text-end', 'float-start', 'clear-end',
        'text-left-foo', 'flex', 'data-[side=left]:flex',
    ])('accepts the logical or unrelated class %s', (cls) => {
        expect(tokens(`<div className="${cls}" />`)).toEqual([]);
    });

    it('reports the line number of each hit', () => {
        expect(findPhysicalClasses('ok\n<p className="ml-1">')).toEqual([
            { line: 2, token: 'ml-1' },
        ]);
    });
});
