// @vitest-environment jsdom
import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type * as DownloadModule from '@/lib/download';
import '@/test/dom';
import { inertia, resetInertia, setPageProps } from '@/test/inertia';
import EditCorrespondence from './edit';
import type { LetterEditProps, LetterLine } from './types';

const mocks = vi.hoisted(() => ({
    fetchDownload: vi.fn(),
    saveBlob: vi.fn(),
    toastError: vi.fn(),
}));

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/lib/download', async (original) => ({
    ...(await original<typeof DownloadModule>()),
    fetchDownload: mocks.fetchDownload,
    saveBlob: mocks.saveBlob,
}));
vi.mock('@/hooks/use-toast', () => ({
    toast: { error: mocks.toastError, success: vi.fn() },
}));
vi.mock('@/hooks/use-unsaved-changes', () => ({
    useUnsavedChanges: vi.fn(),
}));
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/routes', () => ({ dashboard: () => '/dashboard' }));
vi.mock('@/routes/correspondences', () => ({
    edit: (id: number) => ({ url: `/correspondences/${id}/edit` }),
    index: () => ({ url: '/correspondences' }),
    pdf: (id: number) => ({ url: `/correspondences/${id}/pdf` }),
    word: (id: number) => ({ url: `/correspondences/${id}/word` }),
    update: { url: (id: number) => `/correspondences/${id}` },
}));

type PutOptions = {
    onStart: () => void;
    onSuccess: (page: { component: string; props: unknown }) => void;
    onFinish: () => void;
};

const line = (id: number, role = ''): LetterLine => ({
    id,
    name: `شخص ${id}`,
    national_id: '900000001', // @fake-pii
    phone: '',
    governorate: 'محافظة تجريبية',
    amount_text: '300 شيكل',
    role,
});

const individual = (
    patch: Partial<LetterEditProps> = {},
): LetterEditProps => ({
    letter: {
        id: 7,
        number: '7/2026',
        date: '01-01-2026',
        kind: 'individual',
        kind_label: 'فردية',
        total_text: '300 شيكل',
        reason: 'ظرف تجريبي',
    },
    sentence: { before: 'حيث أنه يمر بـ' },
    lines: [line(11)],
    source: null,
    person: null,
    back: '/case-studies',
    can: { print: true },
    ...patch,
});

const group = (): LetterEditProps => {
    const page = individual();

    return {
        ...page,
        letter: {
            ...page.letter,
            kind: 'group',
            reason: null,
        },
        sentence: null,
        lines: [line(11), line(12, 'معلم')],
    };
};

/** The server answers the next saves with these props. */
function answerWith(props: LetterEditProps): void {
    inertia.router.put.mockImplementation((...args: unknown[]) => {
        const options = args[2] as PutOptions;
        options.onStart();
        options.onSuccess({ component: 'correspondences/edit', props });
        options.onFinish();
    });
}

const pointers = (fine: boolean) =>
    vi.stubGlobal(
        'matchMedia',
        vi.fn((query: string) => ({
            matches: query === '(any-pointer: fine)' ? fine : false,
        })),
    );

const reasonBox = () =>
    screen.getByLabelText('تفاصيل الوضع') as HTMLTextAreaElement;

const saveButton = () =>
    screen.getByRole('button', { name: 'حفظ وطباعة' }) as HTMLButtonElement;

/** Presses save and waits until the page is ready for another press. */
async function save(): Promise<void> {
    fireEvent.click(saveButton());
    await waitFor(() => expect(saveButton().disabled).toBe(false));
}

const file = { ok: true, blob: new Blob(['x']), filename: 'letter.pdf' };

beforeEach(() => {
    resetInertia();
    setPageProps({ errors: {} });
    mocks.fetchDownload.mockResolvedValue(file);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

describe('saving a letter', () => {
    it('downloads after the first and after the second save', async () => {
        answerWith(individual());
        render(<EditCorrespondence {...individual()} />);

        await save();
        await save();

        expect(mocks.saveBlob).toHaveBeenCalledTimes(2);
        expect(mocks.fetchDownload).toHaveBeenCalledWith(
            '/correspondences/7/pdf',
        );
    });

    it('sends only what changed and then shows what the server stored', async () => {
        const stored = individual();
        stored.letter.reason = 'نص محفوظ';
        answerWith(stored);
        render(<EditCorrespondence {...individual()} />);
        fireEvent.change(reasonBox(), { target: { value: 'نص محفوظ.' } });

        await save();

        expect(inertia.router.put).toHaveBeenCalledWith(
            '/correspondences/7',
            { reason: 'نص محفوظ.' },
            expect.anything(),
        );
        expect(reasonBox().value).toBe('نص محفوظ');
    });

    it('shows why a download was refused and works on the next press', async () => {
        mocks.fetchDownload.mockResolvedValueOnce({
            ok: false,
            message: 'تعذّر',
        });
        answerWith(individual());
        render(<EditCorrespondence {...individual()} />);

        await save();
        await save();

        expect(mocks.toastError).toHaveBeenCalledWith('تعذّر');
        expect(mocks.saveBlob).toHaveBeenCalledTimes(1);
    });

    it('waits for a tap on a touch device, until a field changes', async () => {
        pointers(false);
        answerWith(individual());
        render(<EditCorrespondence {...individual()} />);

        await save();

        expect(mocks.fetchDownload).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'تحميل المراسلة' }));
        await waitFor(() => expect(mocks.saveBlob).toHaveBeenCalledTimes(1));
        fireEvent.change(reasonBox(), { target: { value: 'نص آخر' } });
        expect(
            screen.queryByRole('button', { name: 'تحميل المراسلة' }),
        ).toBeNull();
    });

    it('gives the stored letter as a Word file, until a field changes', async () => {
        render(<EditCorrespondence {...individual()} />);

        fireEvent.click(screen.getByRole('button', { name: 'تحميل Word' }));

        await waitFor(() =>
            expect(mocks.fetchDownload).toHaveBeenCalledWith(
                '/correspondences/7/word',
            ),
        );
        fireEvent.change(reasonBox(), { target: { value: 'نص آخر' } });
        expect(screen.queryByRole('button', { name: 'تحميل Word' })).toBeNull();
    });

    it('only saves for someone who may not view letters', () => {
        answerWith(individual({ can: { print: false } }));
        render(
            <EditCorrespondence {...individual({ can: { print: false } })} />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'حفظ' }));

        expect(mocks.fetchDownload).not.toHaveBeenCalled();
        expect(screen.getByRole('note').textContent).toContain('صلاحية');
    });
});

describe('the fields', () => {
    it('gives one field to each line of a group letter', () => {
        render(<EditCorrespondence {...group()} />);

        expect(screen.getAllByRole('textbox')).toHaveLength(2);
        expect(
            (screen.getByLabelText('صفة شخص 12') as HTMLInputElement).value,
        ).toBe('معلم');
    });

    it('moves to the next role on Enter instead of saving', () => {
        render(<EditCorrespondence {...group()} />);
        const first = screen.getByLabelText('صفة شخص 11');
        first.focus();

        fireEvent.keyDown(first, { key: 'Enter' });

        expect(document.activeElement).toBe(
            screen.getByLabelText('صفة شخص 12'),
        );
        expect(inertia.router.put).not.toHaveBeenCalled();
    });

    it('shows the phone of each name, or says it is missing', () => {
        const phone = '0590000001'; // @fake-pii
        const lines = [{ ...line(11), phone }, line(12)];
        render(<EditCorrespondence {...group()} lines={lines} />);

        expect(screen.getByText(phone)).toBeTruthy();
        expect(screen.getAllByText('الجوال غير مسجّل')).toHaveLength(1);
    });

    it('ties a refusal to its own line', () => {
        setPageProps({ errors: { 'roles.12': 'الصفة طويلة' } });
        render(<EditCorrespondence {...group()} />);

        const invalid = screen.getByLabelText('صفة شخص 12');
        const other = screen.getByLabelText('صفة شخص 11');

        expect(invalid.getAttribute('aria-invalid')).toBe('true');
        expect(other.getAttribute('aria-invalid')).toBeNull();
        expect(screen.getByRole('alert').textContent).toBe('الصفة طويلة');
    });

    it('keeps the way back it opened with', () => {
        const { rerender } = render(<EditCorrespondence {...individual()} />);

        rerender(
            <EditCorrespondence {...individual({ back: '/correspondences' })} />,
        );

        expect(
            screen.getByRole('link', { name: 'رجوع' }).getAttribute('href'),
        ).toBe('/case-studies');
    });
});
