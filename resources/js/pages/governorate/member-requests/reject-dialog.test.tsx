// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { RejectDialog } from './reject-dialog';

const post = vi.fn();
const errors: Record<string, string> = {};

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => ({
            data: initial,
            setData: vi.fn(),
            errors,
            processing: false,
            reset: vi.fn(),
            clearErrors: vi.fn(),
            post,
        }),
    };
});
vi.mock('@/routes/governorate/member-requests', () => ({
    reject: { url: (id: number) => `/governorate/member-requests/${id}/reject` },
}));

afterEach(() => {
    cleanup();
    post.mockReset();
    delete errors.reason;
});

const renderDialog = () =>
    render(<RejectDialog requestId={5} open onOpenChange={vi.fn()} />);

describe('RejectDialog', () => {
    it('asks for the reason and shows the counter', () => {
        renderDialog();

        expect(screen.getByLabelText(/سبب الرفض/)).toBeTruthy();
        expect(screen.getByText('0 / 500')).toBeTruthy();
    });

    it('posts the rejection to the request', () => {
        renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'رفض الطلب' }));

        expect(post).toHaveBeenCalledWith(
            '/governorate/member-requests/5/reject',
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows the server error under the field', () => {
        errors.reason = 'سبب الرفض مطلوب.';
        renderDialog();

        expect(screen.getByText('سبب الرفض مطلوب.')).toBeTruthy();
    });
});
