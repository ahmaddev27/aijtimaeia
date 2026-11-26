import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { Button } from '@/components/ui/button';

const render = (props: Record<string, unknown> = {}) =>
    renderToStaticMarkup(createElement(Button, props, 'حفظ'));

describe('Button', () => {
    it('renders a plain button without a spinner', () => {
        const html = render();

        expect(html).toContain('حفظ');
        expect(html).not.toContain('animate-spin');
        expect(html).not.toContain('aria-busy');
        expect(html).not.toContain('disabled=""');
    });

    it('shows a spinner, disables itself and is marked busy while loading', () => {
        const html = render({ loading: true });

        expect(html).toContain('animate-spin');
        expect(html).toContain('aria-busy="true"');
        expect(html).toContain('disabled=""');
    });

    it('keeps the label in the layout so the width does not change', () => {
        const html = render({ loading: true });

        expect(html).toContain('invisible');
        expect(html).toContain('حفظ');
    });

    it('stays disabled without a spinner when only disabled', () => {
        const html = render({ disabled: true });

        expect(html).toContain('disabled=""');
        expect(html).not.toContain('animate-spin');
    });
});
