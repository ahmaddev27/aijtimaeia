// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import MartyrStart from './martyr-start';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (key: keyof T, value: string) =>
                    setData((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
                post,
            };
        },
    };
});

const typeAndSend = (value: string) => {
    fireEvent.change(screen.getByLabelText(/رقم هوية الشهيد/), {
        target: { value },
    });
    fireEvent.click(screen.getByRole('button', { name: 'متابعة' }));
};

afterEach(() => {
    cleanup();
    post.mockReset();
});

describe('the martyr lookup', () => {
    it('refuses a short id in the browser', () => {
        render(<MartyrStart letterhead_url={null} verify_url="/verify" />);

        typeAndSend('123');

        expect(screen.getByText('رقم الهوية يجب أن يكون 9 أرقام')).toBeTruthy();
        expect(post).not.toHaveBeenCalled();
    });

    it('asks the server about a nine-digit id', () => {
        render(<MartyrStart letterhead_url={null} verify_url="/verify" />);

        typeAndSend('1'.repeat(9));

        expect(post).toHaveBeenCalledWith('/verify', expect.anything());
    });
});
