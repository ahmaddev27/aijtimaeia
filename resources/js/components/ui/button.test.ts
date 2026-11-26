import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { Pencil } from 'lucide-react';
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

    it('renders the icon hidden from assistive technology before the label', () => {
        const html = render({ icon: Pencil });

        expect(html).toContain('aria-hidden="true"');
        expect(html).toContain('lucide-pencil');
        expect(html.indexOf('lucide-pencil')).toBeLessThan(html.indexOf('حفظ'));
    });

    it('swaps the icon for the spinner and keeps the label while loading', () => {
        const html = render({ icon: Pencil, loading: true });

        expect(html).toContain('animate-spin');
        expect(html).not.toContain('lucide-pencil');
        expect(html).not.toContain('invisible');
        expect(html).toContain('حفظ');
    });

    it('keeps the aria-label of an icon-only button', () => {
        const html = renderToStaticMarkup(
            createElement(Button, { size: 'icon', icon: Pencil, 'aria-label': 'تعديل' }),
        );

        expect(html).toContain('aria-label="تعديل"');
        expect(html).toContain('lucide-pencil');
    });

    it('has a soft destructive variant', () => {
        expect(render({ variant: 'soft-destructive' })).toContain('text-destructive');
    });
});
