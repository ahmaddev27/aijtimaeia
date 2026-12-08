import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const source = (name: string): string =>
    readFileSync(fileURLToPath(new URL(name, import.meta.url)), 'utf8');

/**
 * Opening a letter marks it as opened and writes an audit entry, so a hover
 * prefetch of its page would mark it read by a mouse pass alone.
 */
describe('incoming letter links', () => {
    it.each(['./index.tsx', './show.tsx', './request.tsx'])(
        'never prefetch in %s',
        (file) => {
            expect(source(file)).not.toMatch(/prefetch/);
        },
    );

    it('keeps the clickable row free of prefetch', () => {
        expect(source('../../components/list-table.tsx')).not.toMatch(
            /prefetch/,
        );
    });
});
