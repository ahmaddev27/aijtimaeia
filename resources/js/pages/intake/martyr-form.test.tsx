// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import MartyrUpdateForm from './martyr-form';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (next: (current: T) => T) => setData(next),
                errors: {},
                processing: false,
                transform: vi.fn(),
                post,
            };
        },
    };
});

const props = {
    letterhead_url: null,
    national_id: '1'.repeat(9),
    prefill: { full_name: 'اسم محفوظ' },
    submit_url: '/martyrs/form',
    options: {
        genders: [],
        marital_statuses: [],
        currencies: [],
        governorates: [],
        ranks: [],
        health_statuses: [],
        housing_statuses: [],
        info_sources: [],
    },
};
const send = () =>
    fireEvent.click(screen.getByRole('button', { name: 'إرسال التحديث' }));

afterEach(() => {
    cleanup();
    post.mockReset();
});

describe('the public martyr form', () => {
    it('opens with the stored values, the id read-only and the one-time notice', () => {
        render(<MartyrUpdateForm {...props} />);

        const id = screen.getByLabelText(/رقم هوية الشهيد/) as HTMLInputElement;

        expect(id.readOnly).toBe(true);
        expect(id.value).toBe(props.national_id);
        expect(
            (screen.getByLabelText(/اسم الشهيد رباعياً/) as HTMLInputElement).value,
        ).toBe('اسم محفوظ');
        expect(screen.getByText(/مرة واحدة فقط/)).toBeTruthy();
        expect(screen.getByText(/حقول ناقصة/)).toBeTruthy();
    });

    it('sends nothing until the family confirms', () => {
        render(<MartyrUpdateForm {...props} />);

        send();
        expect(post).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'رجوع للمراجعة' }));
        expect(post).not.toHaveBeenCalled();

        send();
        fireEvent.click(screen.getByRole('button', { name: 'تأكيد الإرسال' }));

        expect(post).toHaveBeenCalledWith('/martyrs/form', expect.anything());
    });
});
