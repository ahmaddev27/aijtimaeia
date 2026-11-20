import { describe, expect, it } from 'vitest';
// @ts-expect-error plain ESM script without type declarations
import { initialChunkFiles } from './check-bundle-size.mjs';

describe('initialChunkFiles', () => {
    it('follows static imports once and ignores dynamic ones', () => {
        const manifest = {
            entry: { file: 'a.js', imports: ['shared', 'other'], dynamicImports: ['page'] },
            shared: { file: 'b.js', imports: ['other'] },
            other: { file: 'c.js' },
            page: { file: 'p.js' },
        };

        expect(initialChunkFiles(manifest, 'entry')).toEqual(['a.js', 'b.js', 'c.js']);
    });
});
