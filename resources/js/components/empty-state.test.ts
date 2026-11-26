import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { EmptyState } from '@/components/empty-state';

const render = (kind?: 'none' | 'filtered') =>
    renderToStaticMarkup(createElement(EmptyState, { kind, title: 'عنوان' }));

describe('EmptyState', () => {
    it('shows the inbox when nothing exists yet', () => {
        expect(render('none')).toContain('lucide-inbox');
    });

    it('shows a crossed search when filters hide the rows', () => {
        expect(render('filtered')).toContain('lucide-search-x');
    });
});
