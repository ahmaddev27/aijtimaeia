// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { inertia } from '@/test/inertia';
import { UserCreateDialog } from './user-create-dialog';

const post = vi.hoisted(() => vi.fn());
const reset = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setData({ ...data, [key]: value }),
                errors: {},
                processing: false,
                reset,
                clearErrors: vi.fn(),
                post,
            };
        },
    };
});

afterEach(() => {
    cleanup();
    post.mockReset();
    reset.mockReset();
    inertia.router.get.mockReset();
});

describe('UserCreateDialog', () => {
    it('stays off the list after a successful create so the password page remains', () => {
        post.mockImplementation(
            (_url: string, options: { onSuccess: () => void }) =>
                options.onSuccess(),
        );
        const onOpenChange = vi.fn();
        render(
            <UserCreateDialog
                open
                onOpenChange={onOpenChange}
                governorates={[]}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: /إنشاء المستخدم/ }));

        expect(post).toHaveBeenCalledOnce();
        expect(reset).toHaveBeenCalled();
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(inertia.router.get).not.toHaveBeenCalled();
    });

    it('still closes through the list when the admin cancels', () => {
        const onOpenChange = vi.fn();
        render(
            <UserCreateDialog
                open
                onOpenChange={onOpenChange}
                governorates={[]}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
