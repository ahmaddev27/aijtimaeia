// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ColumnPicker } from '@/components/persons/column-picker';
import type { ColumnOption } from '@/lib/persons';
import '@/test/dom';

afterEach(cleanup);

const OPTIONS: ColumnOption[] = [
    { key: 'name', label: 'الاسم', required: true },
    { key: 'phone', label: 'الهاتف', required: false },
    { key: 'region', label: 'المنطقة', required: false },
];

function openPicker(visible: string[]) {
    const onChange = vi.fn();

    render(
        <ColumnPicker
            options={OPTIONS}
            visible={visible}
            onChange={onChange}
        />,
    );
    fireEvent.keyDown(screen.getByRole('button', { name: /الأعمدة/ }), {
        key: 'Enter',
    });

    return onChange;
}

describe('ColumnPicker', () => {
    it('hides a visible column and keeps the option order', () => {
        const onChange = openPicker(['name', 'phone', 'region']);

        fireEvent.click(
            screen.getByRole('menuitemcheckbox', { name: 'الهاتف' }),
        );

        expect(onChange).toHaveBeenCalledWith(['name', 'region']);
    });

    it('shows a hidden column in its place among the options', () => {
        const onChange = openPicker(['name', 'region']);

        fireEvent.click(
            screen.getByRole('menuitemcheckbox', { name: 'الهاتف' }),
        );

        expect(onChange).toHaveBeenCalledWith(['name', 'phone', 'region']);
    });

    it('marks the checked columns and locks the required one', () => {
        openPicker(['name', 'phone']);

        const name = screen.getByRole('menuitemcheckbox', { name: 'الاسم' });
        const phone = screen.getByRole('menuitemcheckbox', { name: 'الهاتف' });
        const region = screen.getByRole('menuitemcheckbox', {
            name: 'المنطقة',
        });

        expect(phone.getAttribute('aria-checked')).toBe('true');
        expect(region.getAttribute('aria-checked')).toBe('false');
        expect(name.getAttribute('aria-disabled')).toBe('true');
    });
});
