import { ShieldAlert } from 'lucide-react';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { CountBadge, EmptyTypes, KpiTile } from './quality-parts';

const row = (value: string, name: string) => ({
    value,
    name,
    total: 0,
    statuses: [],
});

describe('KpiTile', () => {
    it('shows the label and the figure', () => {
        const html = renderToStaticMarkup(
            createElement(KpiTile, {
                label: 'بنود مفتوحة',
                value: 9,
                tone: 'warning',
                icon: ShieldAlert,
            }),
        );

        expect(html).toContain('بنود مفتوحة');
        expect(html).toContain('>9<');
    });
});

describe('CountBadge', () => {
    it('shows a zero as a muted figure with no badge', () => {
        const html = renderToStaticMarkup(
            createElement(CountBadge, {
                row: { value: 'open', name: 'مفتوحة', total: 0, href: '/x' },
            }),
        );

        expect(html).toContain('text-muted-foreground');
        expect(html).not.toContain('data-slot="badge"');
        expect(html).not.toContain('href');
    });

    it.each(['open', 'resolved', 'dismissed'])(
        'keeps the figure of a linked «%s» badge readable under the pointer',
        (value) => {
            const html = renderToStaticMarkup(
                createElement(CountBadge, {
                    row: { value, name: 'بند', total: 32, href: '/x' },
                }),
            );

            expect(html).toContain('href="/x"');
            expect(html).toContain('hover:bg-');
            expect(html).not.toContain('hover:bg-primary/90');
        },
    );
});

describe('EmptyTypes', () => {
    it('folds the types without items into one counted line', () => {
        const html = renderToStaticMarkup(
            createElement(EmptyTypes, {
                rows: [row('address', 'عنوان'), row('phone', 'جوال')],
            }),
        );

        expect(html).toContain('أنواع بلا بنود (2)');
        expect(html).toContain('<details');
    });

    it('renders nothing when every type has items', () => {
        expect(renderToStaticMarkup(createElement(EmptyTypes, { rows: [] }))).toBe(
            '',
        );
    });
});
