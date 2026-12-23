// @vitest-environment jsdom
import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import '@/test/dom';
import { ListTable } from './list-table';

afterEach(cleanup);

describe('ListTable', () => {
    it('positions its scrolling frame so sr-only notes in rows stay inside it', () => {
        const { container } = render(
            <ListTable>
                <tbody />
            </ListTable>,
        );
        const frame = container.firstElementChild;

        expect(frame?.classList.contains('relative')).toBe(true);
        expect(frame?.classList.contains('overflow-auto')).toBe(true);
    });
});
