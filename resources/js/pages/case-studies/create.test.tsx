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
import { formatIsoDate, todayIso } from '@/lib/date-input';
import { storeWithUpdate } from '@/routes/case-studies';
import '@/test/dom';
import CreateCaseStudy from './create';

const post = vi.hoisted(() => vi.fn());
/** What the form's last `transform` would send. */
const sent = vi.hoisted(() => ({ data: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData,
                errors: {},
                processing: false,
                isDirty: false,
                post,
                transform: (change: (value: T) => object) => {
                    sent.data = change(data) as Record<string, unknown>;
                },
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

describe('create case study: study date', () => {
    const field = () =>
        screen.getByLabelText<HTMLInputElement>('تاريخ الدراسة');
    const save = () =>
        fireEvent.click(
            screen.getByRole('button', { name: 'إنشاء دراسة حالة' }),
        );

    it('starts on today and sends it', () => {
        setup(false);

        expect(field().value).toBe(formatIsoDate(todayIso()));
        save();

        expect(post).toHaveBeenCalledTimes(1);
        expect(sent.data.study_date).toBe(todayIso());
    });

    it('sends the typed day', () => {
        setup(false);
        fireEvent.change(field(), { target: { value: '05032026' } });
        save();

        expect(sent.data.study_date).toBe('2026-03-05');
    });

    it('sends a half-typed day as typed, so the server refuses it', () => {
        setup(false);
        fireEvent.change(field(), { target: { value: '0503' } });
        save();

        expect(sent.data.study_date).toBe('05-03');
    });
});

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

const answerTo = (body: unknown) => ({
    ok: true,
    json: () => Promise.resolve(body),
});

const choose = { name: `اختيار ${closeName.full_name}` };

const type = (field: string, value: string) =>
    fireEvent.change(document.querySelector(field) as HTMLElement, {
        target: { value },
    });

/** Types a name by hand and clicks «اختيار»; the person arrives when `arrive` is called. */
async function chooseSlowly(typed: string) {
    let arrive = () => {};
    const person = new Promise((resolve) => {
        arrive = () => resolve(answerTo(prefill));
    });
    vi.stubGlobal(
        'fetch',
        vi
            .fn()
            .mockImplementationOnce(() => json({ names: [closeName] }))
            .mockImplementationOnce(() => person)
            .mockImplementation(() => json({ names: [] })),
    );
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
    type('#person-full-name', typed);
    fireEvent.click(
        await screen.findByRole('button', choose, { timeout: 3000 }),
    );

    return () => act(async () => arrive());
}

describe('create case study: choosing a close name', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('takes the typed name only by its own action', async () => {
        const arrive = await chooseSlowly('شخص تجريبى');
        await arrive();

        expect(
            screen.queryByRole('button', { name: 'استخدم ما كتبته' }),
        ).toBeNull();
        expect(screen.getByText(/الاسم المحفوظ: شخص تجريبي/)).toBeTruthy();
        expect(screen.getByText(/الاسم المكتوب: شخص تجريبى/)).toBeTruthy();
        fireEvent.click(
            screen.getByRole('button', { name: 'استبدل الاسم بالمكتوب' }),
        );
        expect(nameInput()?.value).toBe('شخص تجريبى');
    });

    it('drops the choice when the name changed on the way', async () => {
        const arrive = await chooseSlowly('شخص تجريبى');
        type('#person-full-name', 'آخر تمثيلي');
        await arrive();

        expect(nameInput()?.value).toBe('آخر تمثيلي');
        expect(screen.getByText(/تغيّرت بيانات الشخص/)).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'ليس هو، اسم جديد' }),
        ).toBeNull();
    });

    it('keeps the study typed while the person was on the way', async () => {
        const arrive = await chooseSlowly('شخص تجريبى');
        type('#task-title', 'مهمة تجريبية');
        await arrive();

        expect(
            document.querySelector<HTMLInputElement>('#task-title')?.value,
        ).toBe('مهمة تجريبية');
    });

    it('cannot choose an earlier row while a new name is searched', async () => {
        const arrive = await chooseSlowly('شخص تجريبى');
        type('#person-full-name', 'آخر تمثيلي');
        await arrive();

        expect(
            screen.getByRole<HTMLButtonElement>('button', choose).disabled,
        ).toBe(true);
    });
});
