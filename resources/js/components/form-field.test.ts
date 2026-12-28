import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import {
    FormActions,
    FormField,
    FormGrid,
    FormSection,
} from '@/components/form-field';

const render = (node: Parameters<typeof renderToStaticMarkup>[0]) =>
    renderToStaticMarkup(node);

describe('FormField', () => {
    it('packs its rows at the top so a taller neighbour cannot stretch them', () => {
        const html = render(
            createElement(FormField, {
                label: 'س',
                htmlFor: 'a',
                children: createElement('input', { id: 'a' }),
            }),
        );

        expect(html).toContain('content-start');
    });

    it('marks a required field and shows the error instead of the hint', () => {
        const html = render(
            createElement(
                FormField,
                {
                    label: 'الاسم',
                    htmlFor: 'n',
                    required: true,
                    hint: 'تلميح',
                    error: 'خطأ',
                    children: createElement('input', { id: 'n' }),
                },
            ),
        );

        expect(html).toContain('*');
        expect(html).toContain('خطأ');
        expect(html).not.toContain('تلميح');
    });

    it('gives the error an id and a role so it can be tied to the control', () => {
        const html = render(
            createElement(FormField, {
                label: 'الاسم',
                htmlFor: 'n',
                error: 'خطأ',
                children: createElement('input', { id: 'n' }),
            }),
        );

        expect(html).toMatch(/<p role="alert" id="[^"]+"/);
    });

    it('hands a generated id to a children function', () => {
        const html = render(
            createElement(FormField, {
                label: 'الاسم',
                children: (id: string) => createElement('input', { id }),
            }),
        );
        const [, id] = /<input id="([^"]+)"/.exec(html) ?? [];

        expect(id).toBeTruthy();
        expect(html).toContain(`for="${id}"`);
    });

    it('spans both grid columns when wide', () => {
        const html = render(
            createElement(
                FormField,
                {
                    label: 'العنوان',
                    htmlFor: 'a',
                    wide: true,
                    children: createElement('input', { id: 'a' }),
                },
            ),
        );

        expect(html).toContain('md:col-span-2');
    });
});

describe('FormSection', () => {
    it('is a labelled section with a title and an optional description', () => {
        const html = render(
            createElement(FormSection, {
                title: 'التواصل',
                description: 'وصف',
                children: 'x',
            }),
        );

        expect(html).toContain('<section');
        expect(html).toContain('aria-labelledby');
        expect(html).toContain('التواصل');
        expect(html).toContain('وصف');
    });
});

describe('FormGrid', () => {
    it('is one column under md and two from md', () => {
        const html = render(createElement(FormGrid, null, 'x'));

        expect(html).toContain('grid');
        expect(html).toContain('md:grid-cols-2');
    });
});

describe('FormActions', () => {
    it('is not sticky unless asked', () => {
        expect(render(createElement(FormActions, null, 'x'))).not.toContain('sticky');
    });

    it('aligns its actions to the end side, logical classes only', () => {
        const html = render(createElement(FormActions, null, 'x'));

        expect(html).toContain('justify-end');
        expect(html).not.toMatch(/justify-start|flex-row-reverse/);
    });

    it('sticks above the mobile tab bar and keeps order of its children', () => {
        const html = render(
            createElement(FormActions, {
                sticky: true,
                children: ['أول', 'ثان'],
            }),
        );

        expect(html).toContain('sticky');
        expect(html).toContain('3.5rem+1px+env(safe-area-inset-bottom)');
        expect(html.indexOf('أول')).toBeLessThan(html.indexOf('ثان'));
    });
});
