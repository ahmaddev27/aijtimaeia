import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { Badge } from '@/components/ui/badge';

const render = (variant: 'success' | 'warning' | 'danger' | 'neutral') =>
    renderToStaticMarkup(createElement(Badge, { variant }, 'x'));

describe('Badge soft variants', () => {
    it.each([
        ['success', 'bg-green-50'],
        ['warning', 'bg-amber-50'],
        ['danger', 'bg-red-50'],
        ['neutral', 'bg-muted'],
    ] as const)('%s uses one light background with dark text', (variant, bg) => {
        const html = render(variant);

        expect(html).toContain(bg);
        expect(html).not.toContain('bg-primary');
    });
});
