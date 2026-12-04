// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { PersonFlagFields } from '@/components/persons/person-flag-fields';
import '@/test/dom';

afterEach(cleanup);

function posted(container: HTMLElement) {
    const hidden = container.querySelectorAll<HTMLInputElement>(
        'input[type="hidden"]',
    );

    return Object.fromEntries(
        Array.from(hidden).map((input) => [input.name, input.value]),
    );
}

describe('PersonFlagFields', () => {
    it('posts 0 for both flags when nothing is checked', () => {
        const { container } = render(<PersonFlagFields />);

        expect(posted(container)).toEqual({
            is_leadership: '0',
            in_allowance_list: '0',
        });
    });

    it('starts from the stored flags', () => {
        const { container } = render(
            <PersonFlagFields leadership allowance={false} />,
        );

        expect(
            screen
                .getByRole('checkbox', { name: 'عضو هيئة القيادة' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(posted(container)).toEqual({
            is_leadership: '1',
            in_allowance_list: '0',
        });
    });

    it('posts 1 once a flag is checked and 0 again when it is cleared', () => {
        const { container } = render(<PersonFlagFields />);
        const allowance = screen.getByRole('checkbox', {
            name: 'ضمن كشف النثرية وأمناء السر',
        });

        fireEvent.click(allowance);
        expect(posted(container).in_allowance_list).toBe('1');

        fireEvent.click(allowance);
        expect(posted(container).in_allowance_list).toBe('0');
    });
});
