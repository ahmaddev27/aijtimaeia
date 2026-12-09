import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { Combobox } from '@/components/combobox';

const options = [
    { value: '1', label: 'السهل' },
    { value: '2', label: 'بير سالم' },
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

        expect(html).toContain('value="بير سالم"');
        expect(html).toContain('type="hidden" name="region_id" value="2"');
    });

    it('lets the empty label be changed', () => {
        expect(render({ emptyLabel: '— بدون —' })).toContain(
            'placeholder="— بدون —"',
        );
    });

    it('announces a listbox popup', () => {
        expect(render()).toContain('aria-haspopup="listbox"');
    });

    it('says so when the value is not among the options', () => {
        expect(render({ value: '99' })).toContain('value="قيمة غير متاحة"');
    });

    it('explains why a disabled field is disabled', () => {
        const html = render({
            disabled: true,
            disabledLabel: 'اختر المحافظة أولاً',
        });

        expect(html).toContain('placeholder="اختر المحافظة أولاً"');
    });
});
