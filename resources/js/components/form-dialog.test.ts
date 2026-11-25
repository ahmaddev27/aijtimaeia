import { createElement } from 'react';
import type { ComponentProps } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { FormDialog } from '@/components/form-dialog';

const captured = vi.hoisted(() => ({ content: {} as Record<string, unknown> }));

vi.mock('@/components/ui/dialog', async () => {
    const { createElement: h } = await import('react');
    const box =
        (tag: string) =>
        ({ children }: { children?: React.ReactNode }) =>
            h(tag, null, children);

    return {
        Dialog: ({
            open,
            children,
        }: {
            open: boolean;
            children?: React.ReactNode;
        }) => (open ? h('div', null, children) : null),
        DialogContent: ({
            children,
            ...props
        }: { children?: React.ReactNode } & Record<string, unknown>) => {
            captured.content = props;

            return h('section', null, children);
        },
        DialogHeader: box('header'),
        DialogFooter: box('footer'),
        DialogTitle: box('h2'),
        DialogDescription: box('p'),
    };
});

type Handler = (event: Event) => void;

type Props = Partial<ComponentProps<typeof FormDialog>>;

const render = (props: Props = {}) =>
    renderToStaticMarkup(
        createElement(
            FormDialog,
            {
                open: true,
                onOpenChange: () => {},
                title: 'دور جديد',
                description: 'وصف النافذة',
                onSubmit: () => {},
                ...props,
            },
            createElement('p', { role: 'alert' }, 'الاسم مطلوب'),
        ),
    );

const fakeEvent = () => ({ preventDefault: vi.fn() }) as unknown as Event;

describe('FormDialog', () => {
    beforeEach(() => {
        captured.content = {};
    });

    it('renders the title, description and children inside a real form', () => {
        const html = render();

        expect(html).toContain('دور جديد');
        expect(html).toContain('وصف النافذة');
        expect(html).toContain('الاسم مطلوب');
        expect(html).toContain('<form');
        expect(html).toContain('type="submit"');
    });

    it('uses the Arabic default labels', () => {
        const html = render();

        expect(html).toContain('حفظ');
        expect(html).toContain('إلغاء');
    });

    it('renders nothing while closed', () => {
        expect(render({ open: false })).toBe('');
    });

    it('disables both buttons and shows a spinner while processing', () => {
        const html = render({ processing: true });

        expect(html.match(/disabled=""/g)).toHaveLength(2);
        expect(html).toContain('animate-spin');
    });

    it('keeps the buttons enabled when idle', () => {
        const html = render();

        expect(html).not.toContain('disabled=""');
        expect(html).not.toContain('animate-spin');
    });

    it('blocks Escape and outside clicks only while processing', () => {
        render({ processing: true });
        const busy = fakeEvent();
        (captured.content.onEscapeKeyDown as Handler)(busy);
        const busyOutside = fakeEvent();
        (captured.content.onInteractOutside as Handler)(busyOutside);

        render({ processing: false });
        const idle = fakeEvent();
        (captured.content.onEscapeKeyDown as Handler)(idle);

        expect(busy.preventDefault).toHaveBeenCalled();
        expect(busyOutside.preventDefault).toHaveBeenCalled();
        expect(idle.preventDefault).not.toHaveBeenCalled();
    });

    it('anchors the sheet to the bottom on small screens', () => {
        render();

        expect(String(captured.content.className)).toContain('max-sm:bottom-0');
    });
});
