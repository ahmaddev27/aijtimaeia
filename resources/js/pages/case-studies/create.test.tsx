// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { storeWithUpdate } from '@/routes/case-studies';
import '@/test/dom';
import CreateCaseStudy from './create';

const post = vi.hoisted(() => vi.fn());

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
                post,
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

const lookups = { governorates: [], sectors: [], regions: [], orgTasks: [] };
const options = {
    genders: [{ value: 'male', label: 'ذكر' }],
    marital_statuses: [{ value: 'single', label: 'أعزب' }],
    housing_types: [{ value: 'owned', label: 'ملك' }],
    currencies: [{ value: 'ILS', label: 'شيكل' }],
    committees: [{ id: 1, name: 'لجنة تجريبية' }],
};
const prefill = {
    state: 'found' as const,
    message: null,
    id_status: null,
    person: {
        id: 1,
        national_id: '123456789',
        full_name: 'شخص تجريبي',
        gender: 'male',
        birth_date: null,
        marital_status: null,
        address: null,
        phone_primary: null,
        governorate_id: null,
        sector_id: null,
        region_id: null,
        org_task_id: null,
    },
    previous_letters: [],
    pending: [],
};

function setup(canUpdate: boolean) {
    post.mockReset();
    render(
        <CreateCaseStudy
            prefill={prefill}
            source={null}
            lookups={lookups}
            options={options}
            can_update_person={canUpdate}
            can_create_person
        />,
    );
}

afterEach(cleanup);

describe('create case study: edit person button', () => {
    it('unlocks the person fields on the first click without posting', () => {
        setup(true);

        fireEvent.click(
            screen.getByRole('button', { name: 'تعديل بيانات الشخص' }),
        );

        expect(post).not.toHaveBeenCalled();
        expect(
            screen.getByRole('button', {
                name: 'حفظ التعديلات وإنشاء دراسة حالة',
            }),
        ).toBeTruthy();
    });

    it('posts to the store-with-update route on the second click', () => {
        setup(true);

        fireEvent.click(
            screen.getByRole('button', { name: 'تعديل بيانات الشخص' }),
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'حفظ التعديلات وإنشاء دراسة حالة',
            }),
        );

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(storeWithUpdate().url);
    });

    it('shows no button without the update permission', () => {
        setup(false);

        expect(
            screen.queryByRole('button', { name: 'تعديل بيانات الشخص' }),
        ).toBeNull();
    });
});

const closeName = {
    id: 1,
    full_name: 'شخص تجريبي',
    national_id: null,
    phone_primary: null,
    governorate_id: null,
    relation: 'close',
    relation_label: 'اسم قريب',
};

const json = (body: unknown) =>
    Promise.resolve({ ok: true, json: () => Promise.resolve(body) });

const nameInput = () =>
    document.querySelector<HTMLInputElement>('#person-full-name');

describe('create case study: close names', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('takes a chosen name and goes back to what was typed', async () => {
        const fetch = vi
            .fn()
            .mockImplementationOnce(() => json({ names: [closeName] }))
            .mockImplementationOnce(() => json(prefill));
        vi.stubGlobal('fetch', fetch);
        render(
            <CreateCaseStudy
                prefill={null}
                source={null}
                lookups={lookups}
                options={options}
                can_update_person
                can_create_person
            />,
        );
        fireEvent.click(
            screen.getByRole('button', { name: 'شخص بلا هوية: إدخال يدوي' }),
        );
        fireEvent.change(nameInput() as HTMLInputElement, {
            target: { value: 'شخص تجريبى' },
        });

        fireEvent.click(
            await screen.findByRole(
                'button',
                { name: `اختيار ${closeName.full_name}` },
                { timeout: 3000 },
            ),
        );
        const back = await screen.findByRole('button', {
            name: 'ليس هو، اسم جديد',
        });

        expect(JSON.parse(fetch.mock.calls[1][1].body)).toEqual({
            person_id: 1,
        });
        fireEvent.click(back);
        expect(nameInput()?.value).toBe('شخص تجريبى');
    });
});
