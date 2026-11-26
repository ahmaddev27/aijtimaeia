import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { OptionSelect } from '@/components/option-select';

const short = [
    { value: 'male', label: 'ذكر' },
    { value: 'female', label: 'أنثى' },
];

const render = (props: Record<string, unknown> = {}) =>
    renderToStaticMarkup(
        createElement(OptionSelect, {
            id: 'gender',
            name: 'gender',
            value: '',
            onValueChange: () => {},
            options: short,
            ...props,
        }),
    );

describe('OptionSelect', () => {
    it('is a plain select for a short list and posts its value through a hidden input', () => {
        const html = render({ value: 'male' });

        expect(html).toContain('role="combobox"');
        expect(html).not.toContain('aria-autocomplete="list"');
        expect(html).toContain('type="hidden" name="gender" value="male"');
    });

    it('is a searchable combobox for a long list', () => {
        const long = Array.from({ length: 8 }, (_, i) => ({
            value: String(i),
            label: `خيار ${i}`,
        }));

        expect(render({ options: long })).toContain('aria-autocomplete="list"');
    });

    it('is a combobox when search is asked for, even on a short list', () => {
        expect(render({ searchable: true })).toContain(
            'aria-autocomplete="list"',
        );
    });
});
