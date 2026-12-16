// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { TooltipProvider } from '@/components/ui/tooltip';
import '@/test/dom';
import { ProposalList } from './proposal-list';
import type { ProposalMap } from './proposals';
import type { SendableRequest } from './types';

afterEach(cleanup);

const currencies = [
    { value: 'USD', label: 'دولار' },
    { value: 'ILS', label: 'شيكل' },
];
const chosen = [
    { id: 1, full_name: 'اسم أول تجريبي' },
    { id: 2, full_name: 'اسم ثان تجريبي' },
] as SendableRequest[];

const show = (
    proposals: ProposalMap,
    extra: Partial<Parameters<typeof ProposalList>[0]> = {},
) => {
    const props = {
        chosen,
        proposals,
        currencies,
        errors: {},
        showMissing: false,
        onChange: vi.fn(),
        onApply: vi.fn(),
        onRemove: vi.fn(),
        ...extra,
    };

    render(
        <TooltipProvider>
            <ProposalList {...props} />
        </TooltipProvider>,
    );

    return props;
};

describe('ProposalList', () => {
    it('gives each chosen request its own amount field', () => {
        show({});

        expect(screen.getByLabelText('المبلغ المقترح لـ اسم أول تجريبي')).toBeTruthy();
        expect(screen.getByLabelText('المبلغ المقترح لـ اسم ثان تجريبي')).toBeTruthy();
    });

    it('reports what is typed for a request', () => {
        const props = show({});

        fireEvent.change(
            screen.getByLabelText('المبلغ المقترح لـ اسم أول تجريبي'),
            { target: { value: '120' } },
        );

        expect(props.onChange).toHaveBeenCalledWith(1, { amount: '120' });
    });

    it('totals per currency and keeps the currencies apart', () => {
        show({
            1: { amount: '100', currency: 'ILS' },
            2: { amount: '40', currency: 'USD' },
        });

        const total = screen.getByRole('status').textContent ?? '';

        expect(total).toContain('دولار');
        expect(total).toContain('شيكل');
        expect(total).toContain('40');
        expect(total).toContain('100');
    });

    it('says what is missing only once a send was tried', () => {
        show({}, { showMissing: true });

        expect(screen.getAllByText('المبلغ المقترح مطلوب.').length).toBe(2);
        expect(screen.getAllByText('العملة مطلوبة.').length).toBe(2);
    });

    it('shows the server error beside the request it names', () => {
        show(
            { 1: { amount: '10', currency: 'ILS' } },
            { errors: { 'proposals.1.amount': 'خطأ تجريبي من الخادم' } },
        );

        expect(screen.getByText('خطأ تجريبي من الخادم')).toBeTruthy();
    });

    it('applies the shared amount through the helper button', () => {
        const props = show({});

        fireEvent.change(document.getElementById('proposal-shared-amount')!, {
            target: { value: '55' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'تطبيق على الكل' }));

        expect(props.onApply).toHaveBeenCalledWith({ amount: '55', currency: '' });
    });
});
