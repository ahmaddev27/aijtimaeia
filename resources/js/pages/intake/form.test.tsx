// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import IntakeForm from './form';

const post = vi.hoisted(() => vi.fn());
const latest = vi.hoisted(() => ({ data: {} as Record<string, string> }));

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);
            latest.data = data as Record<string, string>;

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

afterEach(() => {
    cleanup();
    post.mockReset();
});

const props = {
    letterhead_url: null,
    submit_url: '/request',
    options: {
        genders: [{ value: 'male', label: 'ذكر' }],
        marital_statuses: [{ value: 'single', label: 'أعزب' }],
        housing_types: [
            { value: 'owned', label: 'ملك' },
            { value: 'rented', label: 'إيجار' },
        ],
        currencies: [{ value: 'ILS', label: 'شيكل' }],
    },
};
const field = (name: RegExp) => screen.getByLabelText(name) as HTMLInputElement;

describe('the public form', () => {
    it('opens with every field empty', () => {
        render(<IntakeForm {...props} />);

        const values = Object.values(latest.data);

        expect(values.length).toBeGreaterThan(0);
        expect(values.every((value) => value === '')).toBe(true);
        expect(field(/الاسم/).value).toBe('');
    });

    it('asks for the member details and the case-study fields', () => {
        render(<IntakeForm {...props} />);

        const labels = [
            /الجنس/,
            /الحالة الاجتماعية/,
            /نوع السكن/,
            /وصف الحالة/,
        ];

        for (const label of labels) {
            expect(screen.getAllByLabelText(label).length).toBeGreaterThan(0);
        }

        expect(screen.queryByLabelText(/قيمة الإيجار/)).toBeNull();
    });

    it('uses numeric keyboards for the family size and the phone', () => {
        render(<IntakeForm {...props} />);

        const size = field(/عدد أفراد الأسرة/);
        const phone = field(/رقم الجوال/);

        expect(size.getAttribute('inputmode')).toBe('numeric');
        expect(phone.getAttribute('inputmode')).toBe('numeric');
    });

    it('posts the form to the submit address', () => {
        render(<IntakeForm {...props} />);

        fireEvent.change(field(/الاسم/), { target: { value: 'اسم تجريبي' } });
        fireEvent.click(screen.getByRole('button', { name: 'إرسال الطلب' }));

        expect(post).toHaveBeenCalledWith('/request', expect.anything());
        expect(latest.data.full_name).toBe('اسم تجريبي');
    });
});
