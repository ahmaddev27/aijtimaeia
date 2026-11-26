import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { Combobox } from '@/components/combobox';

const options = [
    { value: '1', label: 'غزة' },
    { value: '2', label: 'خان يونس' },
];

const render = (props: Record<string, unknown> = {}) =>
    renderToStaticMarkup(
        createElement(Combobox, {
            id: 'region',
            name: 'region_id',
            value: '',
            onValueChange: () => {},
            options,
            ...props,
        }),
    );

describe('Combobox', () => {
    it('is a closed combobox that offers the empty choice as its placeholder', () => {
        const html = render();

        expect(html).toContain('role="combobox"');
        expect(html).toContain('aria-expanded="false"');
        expect(html).toContain('placeholder="— اختر —"');
        expect(html).not.toContain('role="listbox"');
    });

    it('shows the chosen label and submits the value through a hidden input', () => {
        const html = render({ value: '2' });

        expect(html).toContain('value="خان يونس"');
        expect(html).toContain('type="hidden" name="region_id" value="2"');
    });

    it('lets the empty label be changed', () => {
        expect(render({ emptyLabel: '— بدون —' })).toContain(
            'placeholder="— بدون —"',
        );
    });
});
