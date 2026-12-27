// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ConfirmProvider } from '@/components/confirm-provider';
import '@/test/dom';
import type { Candidates, ListRow, Search } from '@/lib/saved-lists';
import { inertia, resetInertia } from '@/test/inertia';
import { SettleDialog } from './settle-dialog';
import type { SettleMode } from './settle-dialog';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/saved-lists', () => ({ preview: {}, store: {} }));
vi.mock('@/routes/saved-lists/rows', () => ({
    candidates: { url: () => '/candidates' },
    differences: {},
    search: { url: () => '/search' },
    link: { url: () => '/link' },
    add: { url: () => '/add' },
}));
vi.mock('@/routes/persons', () => ({
    show: { url: (id: number) => `/persons/${id}` },
}));
vi.mock('@/routes/case-studies', () => ({ lookupPerson: {} }));

beforeEach(resetInertia);

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const row: ListRow = {
    id: 4,
    row_number: 3,
    name: 'اسم تجريبي معلق',
    national_id_text: null,
    phone_text: null,
    phone_secondary_text: null,
    sector_text: null,
    region_text: null,
    gender_text: null,
    event_date: null,
    event_date_label: null,
    event_date_text: null,
    task_text: null,
    governorate_text: null,
    cut: [],
    status: 'choose',
    diff: [],
    wait: { value: 'possible_same', label: 'قد يكون مسجلاً في الهيكل' },
    link: null,
    person: null,
    aid: null,
};

const candidates = (over: Partial<Candidates> = {}): Candidates => ({
    candidates: [
        {
            person_id: 9,
            name: 'مرشح تجريبي',
            national_id: null,
            birth_date: null,
            phone: null,
            governorate: null,
            deleted: false,
            relation: 'الاسم نفسه',
            holds_id: false,
        },
    ],
    outside: [],
    more: 0,
    add: { with_id: true, without_id: false, holder: null, blocked: null },
    ...over,
});

async function open(
    answer: Candidates,
    shown: ListRow = row,
    mode: SettleMode = 'choose',
) {
    const fetchSpy = vi
        .fn()
        .mockResolvedValueOnce(new Response(JSON.stringify(answer)));
    vi.stubGlobal('fetch', fetchSpy);
    render(
        <ConfirmProvider>
            <SettleDialog
                listId={1}
                row={shown}
                mode={mode}
                onClose={() => {}}
            />
        </ConfirmProvider>,
    );
    await screen.findByRole('heading', { name: 'أقرب الأسماء في الهيكل' });

    return fetchSpy;
}

type Write = {
    onStart: () => void;
    onError: (errors: Record<string, string>) => void;
    onFinish: () => void;
};

const click = (name: string) =>
    fireEvent.click(screen.getByRole('button', { name }));

describe('SettleDialog', () => {
    it('turns only numbers around, not words the file wrote for them', async () => {
        await open(candidates(), {
            ...row,
            national_id_text: 'لا يوجد 1',
            event_date_text: '2024/13/01',
        });

        expect(
            screen.getByText('لا يوجد 1').closest('[dir="ltr"]'),
        ).toBeNull();
        expect(
            screen.getByText('2024/13/01').closest('[dir="ltr"]'),
        ).not.toBeNull();
    });

    it('links the row to the chosen record', async () => {
        await open(candidates());

        click('هذا هو: مرشح تجريبي');

        expect(inertia.router.put).toHaveBeenCalledWith(
            '/link',
            { person_id: 9 },
            expect.anything(),
        );
    });

    it('asks again before a new record when a name is near', async () => {
        await open(candidates());

        click('إضافة إلى الهيكل');
        expect(inertia.router.post).not.toHaveBeenCalled();
        fireEvent.click(await screen.findByRole('button', { name: 'إضافة' }));

        await vi.waitFor(() =>
            expect(inertia.router.post).toHaveBeenCalledWith(
                '/add',
                { with_id: true, confirmed: false },
                expect.anything(),
            ),
        );
    });

    it('names the holder before adding without the ID', async () => {
        await open(
            candidates({
                add: {
                    with_id: false,
                    without_id: true,
                    holder: 'صاحب الرقم التجريبي',
                    blocked: null,
                },
            }),
        );

        expect(
            screen.queryByRole('button', { name: 'إضافة إلى الهيكل' }),
        ).toBeNull();
        click('إضافة بدون رقم الهوية');
        expect(
            await screen.findByText(/مسجل لـ «صاحب الرقم التجريبي»/),
        ).toBeTruthy();
        click('إضافة');

        await vi.waitFor(() =>
            expect(inertia.router.post).toHaveBeenCalledWith(
                '/add',
                { with_id: false, confirmed: true },
                expect.anything(),
            ),
        );
    });

    it('says why nothing can be added and that no name is near', async () => {
        await open(
            candidates({
                candidates: [],
                add: {
                    with_id: false,
                    without_id: false,
                    holder: null,
                    blocked: 'لا يمكن إضافة هذا الاسم: الاسم ناقص',
                },
            }),
        );

        expect(screen.getByText('لا يوجد اسم قريب')).toBeTruthy();
        expect(
            screen.getByText('لا يمكن إضافة هذا الاسم: الاسم ناقص'),
        ).toBeTruthy();
        expect(screen.queryByRole('button', { name: /إضافة/ })).toBeNull();
    });

    it('offers only what the button that opened it asked for', async () => {
        await open(candidates(), row, 'add');

        expect(screen.queryByLabelText('ابحث في الهيكل')).toBeNull();
        cleanup();

        await open(candidates(), row, 'link');

        expect(screen.getByLabelText('ابحث في الهيكل')).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'إضافة إلى الهيكل' }),
        ).toBeNull();
    });

    it('searches the registry with the text in the body', async () => {
        const fetchSpy = await open(candidates());
        fetchSpy.mockResolvedValueOnce(
            new Response(JSON.stringify({ results: [], hint: null })),
        );

        fireEvent.change(screen.getByLabelText('ابحث في الهيكل'), {
            target: { value: 'تجريبي' },
        });
        click('بحث');

        expect(await screen.findByText('لا توجد نتائج في الهيكل')).toBeTruthy();
        expect(fetchSpy.mock.calls[1][0]).toBe('/search');
        expect((fetchSpy.mock.calls[1][1] as { body: string }).body).toBe(
            JSON.stringify({ q: 'تجريبي' }),
        );
    });

    const search = async (result: Search) => {
        const fetchSpy = await open(candidates({ candidates: [] }));
        fetchSpy.mockResolvedValueOnce(new Response(JSON.stringify(result)));
        fireEvent.change(screen.getByLabelText('ابحث في الهيكل'), {
            target: { value: 'تجريبي' },
        });
        click('بحث');
        await screen.findByText(result.hint ?? '');
    };

    it('shows the hint together with the results', async () => {
        await search({
            results: [candidates().candidates[0]],
            hint: 'تظهر أول 25 نتيجة من 130.',
        });

        expect(
            screen.getByRole('button', { name: 'هذا هو: مرشح تجريبي' }),
        ).toBeTruthy();
    });

    it('does not add «no results» to an empty answer with a hint', async () => {
        await search({ results: [], hint: 'اكتب اسماً أطول.' });

        expect(screen.queryByText('لا توجد نتائج في الهيكل')).toBeNull();
    });

    it('brings a refused write into view and lets it be sent again', async () => {
        const scroll = vi.spyOn(Element.prototype, 'scrollIntoView');
        inertia.router.put.mockImplementation((...args: unknown[]) => {
            const options = args[2] as Write;
            options.onStart();
            options.onError({ person_id: 'هذا السجل محذوف أو غير موجود' });
            options.onFinish();
        });
        await open(candidates());

        click('هذا هو: مرشح تجريبي');

        expect(screen.getByText('هذا السجل محذوف أو غير موجود')).toBeTruthy();
        expect(scroll).toHaveBeenCalledWith({ block: 'nearest' });
        click('هذا هو: مرشح تجريبي');
        expect(inertia.router.put).toHaveBeenCalledTimes(2);
        scroll.mockRestore();
    });
});
