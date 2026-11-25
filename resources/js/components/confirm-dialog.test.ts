import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ConfirmDialog } from '@/components/confirm-dialog';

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

            return h('section', { role: props.role as string }, children);
        },
        DialogHeader: box('header'),
        DialogFooter: box('footer'),
        DialogTitle: box('h2'),
        DialogDescription: box('p'),
    };
});

type Handler = (event: unknown) => void;

const render = (props: Record<string, unknown> = {}) =>
    renderToStaticMarkup(
        createElement(ConfirmDialog, {
            open: true,
            onOpenChange: () => {},
            onConfirm: () => {},
            title: 'حذف الدور',
            description: 'سيُحذف الدور نهائياً.',
            ...props,
        }),
    );

describe('ConfirmDialog', () => {
    beforeEach(() => {
        captured.content = {};
    });

    it('is an alertdialog with the title and description', () => {
        const html = render();

        expect(html).toContain('role="alertdialog"');
        expect(html).toContain('حذف الدور');
        expect(html).toContain('سيُحذف الدور نهائياً.');
    });

    it('falls back to the title as the description', () => {
        expect(render({ description: undefined })).toContain(
            '<p>حذف الدور</p>',
        );
    });

    it('takes over the initial focus so Cancel can receive it', () => {
        render();
        const event = { preventDefault: vi.fn() };
        (captured.content.onOpenAutoFocus as Handler)(event);

        expect(event.preventDefault).toHaveBeenCalled();
    });

    it('styles the confirm button as destructive and hides the X', () => {
        const html = render({ destructive: true });

        expect(html).toContain('bg-destructive');
        expect(String(captured.content.className)).toContain(
            '[&>button]:hidden',
        );
    });

    it('keeps the X for non-destructive confirmations', () => {
        const html = render();

        expect(html).not.toContain('bg-destructive');
        expect(String(captured.content.className)).not.toContain(
            '[&>button]:hidden',
        );
    });

    it('disables both buttons and blocks closing while processing', () => {
        const html = render({ processing: true });
        const escape = { preventDefault: vi.fn() };
        (captured.content.onEscapeKeyDown as Handler)(escape);

        expect(html.match(/disabled=""/g)).toHaveLength(2);
        expect(escape.preventDefault).toHaveBeenCalled();
    });

    it('does not block Escape when idle', () => {
        render();
        const escape = { preventDefault: vi.fn() };
        (captured.content.onEscapeKeyDown as Handler)(escape);

        expect(escape.preventDefault).not.toHaveBeenCalled();
    });

    it('uses the given button labels', () => {
        const html = render({ confirmLabel: 'حذف', cancelLabel: 'تراجع' });

        expect(html).toContain('تراجع');
        expect(html).toContain('>حذف<');
    });
});
