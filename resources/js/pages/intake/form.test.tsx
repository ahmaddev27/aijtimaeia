// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import IntakeForm from './form';

const post = vi.hoisted(() => vi.fn());
const latest = vi.hoisted(() => ({ data: {} as Record<string, string> }));
const serverErrors = vi.hoisted(() => ({
    current: {} as Record<string, string>,
}));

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

const BLANK = {
    full_name: '',
    gender: '',
    birth_date: '',
    marital_status: '',
    address: '',
    phone_primary: '',
    task_title: '',
};
const REGISTRY = {
    full_name: 'اسم من السجل',
    gender: 'male',
    birth_date: '1990-02-03',
    marital_status: 'single',
    address: 'عنوان من السجل',
    phone_primary: /* @fake-pii */ '0590000000',
    task_title: 'مهمة من السجل',
};
const props = {
    letterhead_url: null,
    submit_url: '/request',
    prefill: BLANK,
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
    it('opens empty when the registry holds nothing', () => {
        render(<IntakeForm {...props} />);

        const values = Object.values(latest.data);

        expect(values.length).toBeGreaterThan(0);
        expect(values.every((value) => value === '')).toBe(true);
        expect(field(/الاسم/).value).toBe('');
    });

    it('opens with the registry values in the member and task fields', () => {
        render(<IntakeForm {...props} prefill={REGISTRY} />);

        expect(latest.data).toMatchObject(REGISTRY);
        expect(field(/الاسم/).value).toBe('اسم من السجل');
        expect(field(/العنوان/).value).toBe('عنوان من السجل');
        expect(field(/رقم الجوال/).value).toBe(REGISTRY.phone_primary);
        expect(field(/المهمة/).value).toBe('مهمة من السجل');
        expect(latest.data.family_size).toBe('');
    });

    it('lets the member edit a prefilled value', () => {
        render(<IntakeForm {...props} prefill={REGISTRY} />);

        fireEvent.change(field(/الاسم/), { target: { value: 'اسم معدّل' } });

        expect(latest.data.full_name).toBe('اسم معدّل');
    });

    it('keeps the typed values, not the prefill, after a validation error', () => {
        const { rerender } = render(
            <IntakeForm {...props} prefill={REGISTRY} />,
        );

        fireEvent.change(field(/الاسم/), { target: { value: 'اسم معدّل' } });
        serverErrors.current = { family_size: 'عدد أفراد الأسرة مطلوب' };
        rerender(<IntakeForm {...props} prefill={REGISTRY} />);

        expect(screen.getByText('عدد أفراد الأسرة مطلوب')).toBeTruthy();
        expect(field(/الاسم/).value).toBe('اسم معدّل');
        expect(latest.data.full_name).toBe('اسم معدّل');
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

    it('says the request was not sent when the server refuses it', async () => {
        render(<IntakeForm {...props} />);

        fireEvent.click(screen.getByRole('button', { name: 'إرسال الطلب' }));
        act(() => post.mock.calls[0][1].onError());

        expect(await screen.findByText(/لم يُرسل الطلب/)).toBeTruthy();
    });
});
