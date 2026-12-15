// @vitest-environment jsdom
import { cleanup, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { toast, useFlashToast, useToasts } from '@/hooks/use-toast';
import { inertia, resetInertia, setPageProps } from '@/test/inertia';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

type Flash = { id: string | null; status: string | null; error: string | null };

const noFlash: Flash = { id: null, status: null, error: null };

const visit = (flash: Flash) => setPageProps({ flash });

const mount = () =>
    renderHook(() => {
        useFlashToast();

        return useToasts();
    });

beforeEach(() => toast.clear());

afterEach(() => {
    cleanup();
    resetInertia();
});

describe('useFlashToast', () => {
    it('shows an equal status again when the next response has a new id', () => {
        visit({ ...noFlash, id: 'a', status: 'تم الحفظ' });
        const view = mount();

        visit({ ...noFlash, id: 'b', status: 'تم الحفظ' });
        view.rerender();

        expect(view.result.current.map((item) => item.message)).toEqual([
            'تم الحفظ',
            'تم الحفظ',
        ]);
    });

    it('shows an equal error again when the next response has a new id', () => {
        visit({ ...noFlash, id: 'a', error: 'تعذر الحفظ' });
        const view = mount();

        visit({ ...noFlash, id: 'b', error: 'تعذر الحفظ' });
        view.rerender();

        expect(view.result.current.map((item) => item.tone)).toEqual([
            'error',
            'error',
        ]);
    });

    it('does not show the same response twice (a partial reload keeps the flash)', () => {
        visit({ ...noFlash, id: 'a', status: 'تم الحفظ' });
        const view = mount();

        visit({ ...noFlash, id: 'a', status: 'تم الحفظ' });
        view.rerender();

        expect(view.result.current).toHaveLength(1);
    });

    it('shows the status and the error of one response together', () => {
        visit({ id: 'a', status: 'تم', error: 'تعذر' });

        expect(mount().result.current.map((item) => item.tone)).toEqual([
            'success',
            'error',
        ]);
    });

    it('shows nothing for a response without a flash', () => {
        visit(noFlash);

        expect(mount().result.current).toHaveLength(0);
        expect(inertia.page.props.flash).toEqual(noFlash);
    });
});
