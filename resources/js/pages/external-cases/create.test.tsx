// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import CreateExternalCase from './create';
import type { GovernorateScope, LookupResult } from './types';

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (next: T | ((current: T) => T)) =>
                    setData(typeof next === 'function' ? next(data) : next),
                errors: {},
                processing: false,
                isDirty: false,
                post: vi.fn(),
            };
        },
    };
});

vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}));

vi.mock('@/hooks/use-unsaved-changes', () => ({
    useUnsavedChanges: () => {},
    leaveWithoutWarning: (run: () => void) => run(),
}));

const lookups = {
    governorates: [
        { id: 1, name: 'محافظة أولى' },
        { id: 2, name: 'محافظة ثانية' },
    ],
};
const options = {
    genders: [{ value: 'male', label: 'ذكر' }],
    marital_statuses: [{ value: 'single', label: 'أعزب' }],
    housing_types: [{ value: 'owned', label: 'ملك' }],
    currencies: [{ value: 'ILS', label: 'شيكل' }],
};
const idStatus = { value: 'valid' as const, label: 'سليمة' };
// Built in code so no ID-shaped literal sits in the source.
const typedId = '7'.repeat(9);

const previousCase = (id: number, isOpen: boolean) => ({
    id,
    number: `${id}/2026`,
    date: '2026-01-05',
    status: isOpen ? 'pending' : 'disbursed',
    status_label: isOpen ? 'قيد الانتظار' : 'تم الصرف',
    amount: '100.00',
    currency: 'ILS',
    currency_label: 'شيكل',
    is_open: isOpen,
});

function respondWith(result: LookupResult) {
    vi.stubGlobal(
        'fetch',
        vi.fn(async () => ({ ok: true, json: async () => result })),
    );
}

async function lookup(
    result: LookupResult,
    scope: GovernorateScope = { all: true, own_id: null },
) {
    respondWith(result);
    render(
        <CreateExternalCase
            lookups={lookups}
            options={options}
            governorate={scope}
        />,
    );
    fireEvent.change(document.querySelector('#national-id')!, {
        target: { value: typedId },
    });
    fireEvent.click(screen.getByRole('button', { name: 'بحث' }));
}

beforeEach(() => {
    vi.unstubAllGlobals();
});
afterEach(cleanup);

describe('create external case', () => {
    it('shows only the national id field at step 1', () => {
        render(
            <CreateExternalCase
                lookups={lookups}
                options={options}
                governorate={{ all: true, own_id: null }}
            />,
        );

        expect(document.querySelector('#national-id')).not.toBeNull();
        expect(screen.queryByText('بيانات الشخص')).toBeNull();
        expect(screen.queryByText('وصف الحالة')).toBeNull();
    });

    it('blocks a structure member and links to the case study form', async () => {
        await lookup({ state: 'structure', message: 'هذا الشخص من أعضاء الهيكل' });

        expect(await screen.findByText('هذا الشخص من أعضاء الهيكل')).toBeTruthy();
        expect(screen.queryByText('بيانات الشخص')).toBeNull();
        expect(
            screen.getByRole('link', { name: /إنشاء دراسة حالة/ }),
        ).toBeTruthy();
    });

    it('blocks a person of another governorate', async () => {
        await lookup({
            state: 'other_governorate',
            message: 'الشخص مسجل في محافظة أخرى',
        });

        expect(await screen.findByText('الشخص مسجل في محافظة أخرى')).toBeTruthy();
        expect(screen.queryByText('بيانات الشخص')).toBeNull();
    });

    it('prefills a found person and highlights the open case', async () => {
        await lookup({
            state: 'found',
            message: null,
            id_status: idStatus,
            person: {
                national_id: typedId,
                full_name: 'شخص تجريبي',
                gender: 'male',
                birth_date: null,
                marital_status: 'single',
                phone: null,
                governorate_id: 1,
                address: null,
            },
            previous_cases: [previousCase(4, true), previousCase(3, false)],
        });

        expect(await screen.findByText('بيانات الشخص')).toBeTruthy();
        const name = document.querySelector<HTMLInputElement>(
            '#person-full-name',
        );

        expect(name?.value).toBe('شخص تجريبي');
        expect(
            screen.getByText('لهذا الشخص حالة مفتوحة لم تُغلق بعد'),
        ).toBeTruthy();
        const rows = document.querySelectorAll('li[data-open]');

        expect(rows[0].getAttribute('data-open')).toBe('true');
        expect(rows[1].getAttribute('data-open')).toBe('false');
    });

    it('opens an empty step 2 for a new person', async () => {
        await lookup({ state: 'new', message: null, id_status: idStatus });

        await waitFor(() =>
            expect(document.querySelector('#person-full-name')).not.toBeNull(),
        );
        expect(
            document.querySelector<HTMLInputElement>('#person-full-name')
                ?.value,
        ).toBe('');
        expect(screen.queryByText('لهذا الشخص حالات سابقة')).toBeNull();
    });

    it('forces and locks the governorate of a scoped user', async () => {
        await lookup(
            { state: 'new', message: null, id_status: idStatus },
            { all: false, own_id: 2 },
        );

        await waitFor(() =>
            expect(document.querySelector('#person-governorate')).not.toBeNull(),
        );
        const select = document.querySelector('#person-governorate');

        expect(select?.hasAttribute('disabled')).toBe(true);
        expect(select?.textContent).toContain('محافظة ثانية');
    });

    it('returns to step 1 when the id is changed', async () => {
        await lookup({ state: 'new', message: null, id_status: idStatus });
        await screen.findByText('بيانات الشخص');

        fireEvent.change(document.querySelector('#national-id')!, {
            target: { value: '1' },
        });

        expect(screen.queryByText('بيانات الشخص')).toBeNull();
    });
});
