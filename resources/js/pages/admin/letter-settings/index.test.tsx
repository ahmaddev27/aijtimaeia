// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import { inertia, resetInertia, setPageProps } from '@/test/inertia';
import '@/test/dom';
import LetterSettings from './index';

const form = vi.hoisted(() => ({ submit: vi.fn() }));

// The real <Form> posts through Inertia's router; this stand-in keeps its contract that matters
// here: a DOM `submit` event is prevented and handed to `submit()`, which sends no DOM event.
vi.mock('@inertiajs/react', async () => {
    const react = await import('react');
    const base = (await import('@/test/inertia')).inertiaMock();

    const Form = react.forwardRef<
        { submit: () => void },
        Record<string, unknown> & {
            children: (state: object) => ReactNode;
        }
    >(function Form({ children, options, action, method, ...props }, ref) {
        void options;
        void action;
        void method;
        react.useImperativeHandle(ref, () => ({ submit: form.submit }));

        return react.createElement(
            'form',
            {
                ...props,
                onSubmit: (event: { preventDefault: () => void }) => {
                    event.preventDefault();
                    form.submit();
                },
            },
            // forwardRef's PropsWithoutRef widens an index-signature props type to unknown.
            (children as (state: object) => ReactNode)({
                processing: false,
                recentlySuccessful: false,
                submit: form.submit,
            }),
        );
    });

    return { ...base, Form };
});
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => children,
}));
vi.mock('@/routes', () => ({ dashboard: () => '/' }));
vi.mock('@/routes/admin/letter-settings', () => {
    const route = (url: string) => ({ form: () => ({ action: url }) });

    return {
        edit: () => '/admin/letter-settings',
        nextNumber: route('/admin/letter-settings/next-number'),
        update: route('/admin/letter-settings'),
    };
});
vi.mock('@/routes/admin/letter-settings/header-image', () => {
    const route = (url: string) => ({ form: () => ({ action: url }) });

    return { store: route('/header-image'), destroy: route('/header-image') };
});

const flush = () => act(async () => {});

const screenWith = (headerMode: 'blank' | 'image') => (
    <ConfirmProvider>
        <LetterSettings
            settings={{
                signatory_name: 'x',
                recipient_name: 'y',
                recipient_title: '',
                second_signatory_name: '',
                second_signatory_title: '',
                header_mode: headerMode,
                paper_size: 'A4',
                max_pdf_rows: 10,
            }}
            recipient_set
            has_header_image={headerMode === 'image'}
            next_number={{ year: 2026, next: 5 }}
        />
    </ConfirmProvider>
);

function open() {
    setPageProps({ errors: {} }, '/admin/letter-settings?tab=number');

    return render(screenWith('blank'));
}

beforeEach(() => {
    resetInertia();
    form.submit.mockReset();
});
afterEach(cleanup);

describe('next outgoing number form', () => {
    const numberForm = () =>
        (document.getElementById('next_number') as HTMLInputElement)
            .form as HTMLFormElement;

    it('asks first, and sends nothing when the user cancels', async () => {
        open();
        fireEvent.submit(numberForm());
        await flush();

        expect(screen.getByRole('alertdialog')).toBeTruthy();
        expect(form.submit).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));
        await flush();

        expect(form.submit).not.toHaveBeenCalled();
        expect(inertia.router.post).not.toHaveBeenCalled();
    });

    it('submits exactly once after the user confirms', async () => {
        open();
        fireEvent.submit(numberForm());
        await flush();
        fireEvent.click(screen.getByRole('button', { name: 'رفع الرقم' }));
        await flush();

        expect(form.submit).toHaveBeenCalledTimes(1);
    });
});

describe('letterhead choice', () => {
    it('follows the mode the server set when an image is uploaded', () => {
        const { rerender } = open();
        const choice = () => document.getElementById('header_mode');

        expect(choice()?.textContent).toContain('ورقة بيضاء');

        rerender(screenWith('image'));

        expect(choice()?.textContent).toContain('صورة الترويسة');
    });
});
