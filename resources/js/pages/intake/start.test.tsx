// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import IntakeStart from './start';

const post = vi.hoisted(() => vi.fn());
const serverErrors = vi.hoisted(() => ({
    current: {} as Record<string, string>,
}));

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
                errors: serverErrors.current,
                processing: false,
                post,
            };
        },
    };
});

afterEach(() => {
    cleanup();
    post.mockReset();
    serverErrors.current = {};
});

const props = {
    letterhead_url: null,
    verify_url: '/verify',
    code_digits: 8,
};
const HEADING = 'لجنة الشؤون الاجتماعية';
const field = (name: RegExp) => screen.getByLabelText(name) as HTMLInputElement;

describe('the check page', () => {
    it('shows the heading as text and hides the image when none is set', () => {
        render(<IntakeStart {...props} />);

        expect(screen.getByRole('heading', { name: HEADING })).toBeTruthy();
        expect(document.querySelector('img')).toBeNull();
    });

    it('shows the letterhead image above the heading when one is set', () => {
        render(<IntakeStart {...props} letterhead_url="/letterhead" />);

        const image = document.querySelector('img');
        const heading = screen.getByRole('heading', { name: HEADING });
        const order = (image as Element).compareDocumentPosition(heading);

        expect(image?.getAttribute('src')).toBe('/letterhead');
        expect(order & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it('uses numeric keyboards for the id and the ticket', () => {
        render(<IntakeStart {...props} />);

        expect(field(/رقم الهوية/).getAttribute('inputmode')).toBe('numeric');
        expect(field(/رقم التذكرة/).getAttribute('inputmode')).toBe('numeric');
    });

    it('turns Arabic-Indic digits into Western digits and posts', () => {
        render(<IntakeStart {...props} />);

        fireEvent.change(field(/رقم الهوية/), {
            target: { value: '١٢٣٤٥٦٧٨٩' },
        });
        fireEvent.change(field(/رقم التذكرة/), {
            target: { value: '٤٥٦٧٨٩٠١' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'متابعة' }));

        expect(post).toHaveBeenCalledWith('/verify', expect.anything());
        expect(field(/رقم الهوية/).value).toBe('123456789');
        expect(field(/رقم التذكرة/).value).toBe('45678901');
    });

    it('takes the length of the ticket from the server: the limit and the hint', () => {
        render(<IntakeStart {...props} code_digits={8} />);

        expect(field(/رقم التذكرة/).maxLength).toBe(8);
        expect(screen.getByText('رقم من 8 خانات')).toBeTruthy();

        cleanup();
        render(<IntakeStart {...props} code_digits={10} />);

        expect(field(/رقم التذكرة/).maxLength).toBe(10);
        expect(screen.getByText('رقم من 8 إلى 10 خانات')).toBeTruthy();
    });

    it('hints that the id is a number of 9 digits', () => {
        render(<IntakeStart {...props} />);

        expect(screen.getByText('رقم من 9 خانات')).toBeTruthy();
    });

    it('refuses an id that is not 9 digits before posting, with an inline error', () => {
        render(<IntakeStart {...props} />);

        fireEvent.change(field(/رقم الهوية/), { target: { value: '12345' } });
        fireEvent.change(field(/رقم التذكرة/), {
            target: { value: '45678901' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'متابعة' }));

        expect(post).not.toHaveBeenCalled();
        expect(screen.getByText('رقم الهوية يجب أن يكون 9 أرقام')).toBeTruthy();
    });

    it('posts once the id has 9 digits and clears the inline error', () => {
        render(<IntakeStart {...props} />);

        fireEvent.change(field(/رقم الهوية/), { target: { value: '123' } });
        fireEvent.click(screen.getByRole('button', { name: 'متابعة' }));
        fireEvent.change(field(/رقم الهوية/), {
            target: { value: '123456789' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'متابعة' }));

        expect(post).toHaveBeenCalledTimes(1);
        expect(screen.queryByText('رقم الهوية يجب أن يكون 9 أرقام')).toBeNull();
    });

    it('shows the one failure message the server sends', () => {
        serverErrors.current = { verification: 'تعذّر التحقق من البيانات' };
        render(<IntakeStart {...props} />);

        const message = screen.getByRole('alert').textContent;

        expect(message).toContain('تعذّر التحقق من البيانات');
    });
});
