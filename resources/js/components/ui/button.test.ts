import { Pencil } from 'lucide-react';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { Button } from '@/components/ui/button';
import { TooltipProvider } from '@/components/ui/tooltip';

const render = (props: Record<string, unknown>, label?: string) =>
    renderToStaticMarkup(
        createElement(
            TooltipProvider,
            null,
            createElement(Button, { type: 'button', ...props }, label),
        ),
    );

describe('Button', () => {
    it('renders an icon-only button with its label and a tooltip trigger', () => {
        const html = render({
            size: 'icon',
            icon: Pencil,
            'aria-label': 'تعديل',
        });

        expect(html).toContain('aria-label="تعديل"');
        expect(html).toContain('data-state="closed"');
        expect(html).toContain('<svg');
    });

    it('does not add a tooltip to a labelled button', () => {
        const html = render({ icon: Pencil }, 'حفظ');

        expect(html).toContain('حفظ');
        expect(html).not.toContain('data-state');
    });

    it('keeps the name equal to the label while loading', () => {
        const html = render({ icon: Pencil, loading: true }, 'حفظ');

        expect(html).toContain('aria-busy="true"');
        expect(html).toContain('disabled=""');
        expect(html).not.toContain('جارٍ التنفيذ');
        expect(html).toContain('حفظ');
    });

    it('hides the overlay spinner from assistive tech when there is no icon', () => {
        const html = render({ loading: true }, 'حفظ');

        expect(html).toContain('aria-busy="true"');
        expect(html).toContain('aria-hidden="true"');
        expect(html).not.toContain('جارٍ التنفيذ');
    });

    it('is not busy when idle', () => {
        expect(render({ icon: Pencil }, 'حفظ')).not.toContain('aria-busy');
    });
});
