// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useRef, useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { EditDisbursement } from './disbursement-money';
import EditCaseStudy from './edit';

const server = vi.hoisted(() => ({
    put: vi.fn(),
    errors: {} as Record<string, string>,
    unsaved: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);
            const transform = useRef<(value: T) => object>((value) => value);

            return {
                data,
                setData: (next: T | ((current: T) => T)) =>
                    setData(typeof next === 'function' ? next(data) : next),
                errors: server.errors,
                processing: false,
                isDirty: JSON.stringify(data) !== JSON.stringify(initial),
                transform: (callback: (value: T) => object) => {
                    transform.current = callback;
                },
                put: () => server.put(transform.current(data)),
            };
        },
    };
});

vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}));

vi.mock('@/hooks/use-unsaved-changes', () => ({
    useUnsavedChanges: server.unsaved,
}));

vi.mock('@/routes', () => ({ dashboard: () => ({ url: '/dashboard' }) }));
vi.mock('@/routes/case-studies', () => ({
    edit: (id: number) => ({ url: `/case-studies/${id}/edit` }),
    show: (id: number) => ({ url: `/case-studies/${id}` }),
    update: (id: number) => ({ url: `/case-studies/${id}` }),
}));

const MONEY_KEYS = [
    'amount',
    'currency',
    'budget_fund_id',
    'budget_governorate_id',
    'disbursed_on',
    'disbursement_seen',
];

const study = {
    id: 5,
    number: '5/2026',
    person_name: 'شخص تجريبي',
    values: {
        task_title: '',
        family_size: '5',
        housing_type: '',
        housing_condition: '',
        rent_amount: '',
        rent_currency: '',
        case_description: 'وصف تجريبي',
        sender_type: 'other',
        sender_committee_id: '',
        sender_name: 'جهة تجريبية',
    },
};

const options = {
    housing_types: [{ value: 'owned', label: 'ملك' }],
    currencies: [
        { value: 'ILS', label: 'شيكل' },
        { value: 'USD', label: 'دولار' },
    ],
    committees: [],
};

const disbursement = (
    patch: Partial<EditDisbursement> = {},
): EditDisbursement => ({
    can_edit: true,
    amount: '150.00',
    currency: 'ILS',
    currency_label: 'شيكل',
    budget_fund_id: 3,
    budget_governorate_id: null,
    line: 'صندوق تجريبي (معطّلة)',
    governorate: 'محافظة تجريبية',
    disbursed_on: '2026-01-05',
    seen: 'digest-as-read',
    budget: {
        remaining: [],
        governorates: [],
        funds: [{ id: 3, name: 'صندوق تجريبي (معطّلة)', remaining: [] }],
        warning: null,
    },
    letter: { number: '7/2026', shared: false },
    ...patch,
});

const draw = (value: EditDisbursement | null) =>
    render(
        <EditCaseStudy study={study} options={options} disbursement={value} />,
    );

const field = (id: string) => document.getElementById(id) as HTMLInputElement;
const type = (id: string, value: string) =>
    fireEvent.change(field(id), { target: { value } });
const save = () =>
    fireEvent.click(screen.getByRole('button', { name: 'حفظ التعديلات' }));
const sent = () => server.put.mock.calls[0][0] as Record<string, unknown>;
const sentMoneyKeys = () => MONEY_KEYS.filter((key) => key in sent());
const page = () => document.body.textContent ?? '';

beforeEach(() => {
    server.put.mockReset();
    server.unsaved.mockReset();
    server.errors = {};
});
afterEach(cleanup);

describe('EditCaseStudy of a pending study', () => {
    it('has no notice and no money section, and sends no money', () => {
        draw(null);

        expect(screen.queryByRole('heading', { name: 'الصرف' })).toBeNull();
        expect(page()).not.toContain('هذه الدراسة تم صرفها');

        save();

        expect(sentMoneyKeys()).toEqual([]);
        expect(sent().case_description).toBe('وصف تجريبي');
    });
});

describe('EditCaseStudy of a disbursed study', () => {
    it('says the edit is logged and the letter follows under its number', () => {
        draw(disbursement());

        expect(page()).toContain('كل تعديل عليها يُسجَّل باسمك');
        expect(page()).toContain('المراسلة رقم 7/2026 بنفس رقمها وتاريخها');
        expect(page()).not.toContain('تشمل دراسات أخرى');
    });

    it('says when the letter covers other studies too', () => {
        draw(disbursement({ letter: { number: '7/2026', shared: true } }));

        expect(page()).toContain('تشمل دراسات أخرى');
    });

    it('keeps the line it is charged to selected although it is switched off', () => {
        draw(disbursement());

        expect(field('disburse-fund').textContent).toContain(
            'صندوق تجريبي (معطّلة)',
        );
        expect(field('disburse-amount').value).toBe('150');
        expect(field('disbursed-on').value).toBe('05-01-2026');
    });

    it('sends none of the money keys when the money is untouched', () => {
        draw(disbursement());

        save();

        expect(sentMoneyKeys()).toEqual([]);
    });

    it('sends all six once the amount changes', () => {
        draw(disbursement());

        type('disburse-amount', '180');
        save();

        expect(sentMoneyKeys()).toEqual(MONEY_KEYS);
        expect(sent()).toMatchObject({
            amount: '180',
            currency: 'ILS',
            budget_fund_id: 3,
            budget_governorate_id: null,
            disbursed_on: '2026-01-05',
            disbursement_seen: 'digest-as-read',
        });
    });

    it('warns before leaving once only the amount changed', () => {
        draw(disbursement());

        expect(server.unsaved).toHaveBeenLastCalledWith(false);

        type('disburse-amount', '180');

        expect(server.unsaved).toHaveBeenLastCalledWith(true);
    });

    it('sends nothing with an empty date, and says so at the field', () => {
        draw(disbursement());

        type('disbursed-on', '');
        save();

        expect(server.put).not.toHaveBeenCalled();
        expect(screen.getByText('تاريخ الصرف مطلوب.')).toBeTruthy();
    });

    it('sends nothing while the date is half typed', () => {
        draw(disbursement());

        type('disbursed-on', '050');
        save();

        expect(server.put).not.toHaveBeenCalled();
        expect(field('disbursed-on').getAttribute('aria-invalid')).toBe('true');
    });

    it('sends nothing with an emptied amount', () => {
        draw(disbursement());

        type('disburse-amount', '');
        save();

        expect(server.put).not.toHaveBeenCalled();
        expect(screen.getByText('المبلغ مطلوب.')).toBeTruthy();
    });

    it('shows a refusal of the whole save once, at the top', () => {
        server.errors = { status: 'تغيّر الصرف' };
        draw(disbursement());

        expect(screen.getAllByText('تغيّر الصرف')).toHaveLength(1);
        expect(field('disburse-amount').getAttribute('aria-invalid')).not.toBe(
            'true',
        );
    });

    it('offers a reload with the refusal, and none before it', () => {
        draw(disbursement());

        const name = 'إعادة تحميل الصفحة';
        expect(screen.queryByRole('link', { name })).toBeNull();

        cleanup();
        server.errors = { status: 'تغيّر الصرف' };
        draw(disbursement());

        expect(screen.getByRole('link', { name }).getAttribute('href')).toBe(
            '/case-studies/5/edit',
        );
    });

    it('sends no money once the amount is put back to what was read', () => {
        draw(disbursement());

        type('disburse-amount', '180');
        type('disburse-amount', '150');
        save();

        expect(sentMoneyKeys()).toEqual([]);
    });

    it('is read only without the permission, and sends no money', () => {
        draw(disbursement({ can_edit: false }));

        expect(field('disburse-amount')).toBeNull();
        expect(field('disbursed-on')).toBeNull();
        expect(page()).toContain('150.00');
        expect(page()).toContain('صندوق تجريبي (معطّلة)');
        expect(page()).toContain('05-01-2026');
        expect(page()).toContain('يحتاج صلاحيتي الصرف والتراجع عن الصرف');

        save();

        expect(sentMoneyKeys()).toEqual([]);
    });
});
