// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import '@/test/dom';
import {
    OtherNamesLine,
    otherNamesOf,
} from '@/components/persons/other-names-line';

afterEach(cleanup);

describe('OtherNamesLine', () => {
    it('shows every other spelling in one muted line', () => {
        render(<OtherNamesLine names={['سمير الحداد', 'سمير خالد حداد']} />);

        const line = screen.getByText(/ورد أيضاً باسم/);

        expect(line.textContent).toBe(
            'ورد أيضاً باسم: سمير الحداد، سمير خالد حداد',
        );
        expect(line.className).toContain('text-muted-foreground');
    });

    it('renders nothing when there is no other spelling', () => {
        const { container } = render(<OtherNamesLine names={[]} />);

        expect(container.innerHTML).toBe('');
    });

    it('ignores a value that is not a list of names', () => {
        expect(otherNamesOf(undefined)).toEqual([]);
        expect(otherNamesOf('x')).toEqual([]);
        expect(otherNamesOf(['a', 3, ''])).toEqual(['a']);
    });
});
