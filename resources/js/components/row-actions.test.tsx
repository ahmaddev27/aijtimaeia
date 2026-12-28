// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { ClickableRow } from '@/components/list-table';
import { RowActions, hasRowActions, sendState } from '@/components/row-actions';
import type { RowActionRules } from '@/components/row-actions';
import { TooltipProvider } from '@/components/ui/tooltip';
import { fetchDownload } from '@/lib/download';
import { studyRowKit } from '@/pages/case-studies/row-kit';
import type { StudyActionRow as ActionRow } from '@/pages/case-studies/row-kit';
import { inertia, resetInertia } from '@/test/inertia';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/case-studies', () => {
    const show = (id: number, options?: { query?: Record<string, number> }) => ({
        url: `/case-studies/${id}${options?.query ? '?send=1' : ''}`,
    });

    return {
        edit: (id: number) => ({ url: `/case-studies/${id}/edit` }),
        letter: (id: number) => ({ url: `/case-studies/${id}/letter` }),
        show: Object.assign(show, {
            url: (id: number, options?: { query?: Record<string, number> }) =>
                show(id, options).url,
        }),
    };
});
vi.mock('@/routes/correspondences', () => ({
    pdf: (id: number) => ({ url: `/correspondences/${id}/pdf` }),
    word: (id: number) => ({ url: `/correspondences/${id}/word` }),
}));
vi.mock('@/routes/admin/letter-settings', () => ({
    edit: () => ({ url: '/admin/letter-settings' }),
}));
vi.mock('@/lib/download', () => ({
    fetchDownload: vi.fn(async () => ({ ok: false, message: 'x' })),
    saveBlob: vi.fn(),
}));
vi.mock('@/hooks/use-toast', () => ({ toast: { error: vi.fn() } }));

beforeEach(resetInertia);
afterEach(() => {
    cleanup();
    vi.clearAllMocks();
});

const rules: RowActionRules = {
    canPrint: true,
    canCorrespond: true,
    canUpdate: true,
    canDelete: true,
    canDisburse: true,
    canViewLetters: true,
    recipientSet: true,
    notes: {
        needs_approval: 'يحتاج اعتماد',
        letter_not_viewable: 'لا صلاحية عرض المراسلات',
        not_eligible: 'لا مراسلة',
        not_pending_update: 'لا تعديل لمرفوضة',
        delete_needs_revert: 'لا حذف بعد الصرف',
    },
};

const row = (patch: Partial<ActionRow> = {}): ActionRow => ({
    id: 5,
    number: '5/2026',
    governorate_id: 1,
    governorate: 'محافظة السهل',
    currency: 'USD',
    currency_label: 'دولار',
    status: { value: 'disbursed', label: 'تم الصرف' },
    send_mode: 'create',
    ...patch,
});

const draw = (
    value: ActionRow,
    override: Partial<RowActionRules> = {},
    onAsk = vi.fn(),
    onDelete = vi.fn(),
) =>
    render(
        <TooltipProvider>
            <table>
                <tbody>
                    <ClickableRow href="/case-studies/5">
                        <td>
                            <RowActions
                                row={value}
                                rules={{ ...rules, ...override }}
                                kit={studyRowKit}
                                onAsk={onAsk}
                                onDelete={onDelete}
                            />
                        </td>
                    </ClickableRow>
                </tbody>
            </table>
        </TooltipProvider>,
    );

const send = () =>
    screen.queryByRole('button', { name: 'إرسال مراسلة للدراسة 5/2026' }) ??
    screen.queryByRole('link', { name: 'إرسال مراسلة للدراسة 5/2026' });
const pdf = () =>
    screen.queryByRole('button', { name: 'طباعة دراسة الحالة 5/2026' });

describe('sendState', () => {
    it('asks here for a disbursed study with a currency', () => {
        expect(sendState(row(), rules, studyRowKit)).toEqual({ kind: 'ask' });
    });

    it('sends a pending study to its page when the viewer may disburse', () => {
        expect(
            sendState(row({ send_mode: 'disburse' }), rules, studyRowKit),
        ).toEqual({ kind: 'visit' });
    });

    it('is off, with the reason, for each case that cannot get a letter', () => {
        const reason = (patch: Partial<ActionRow>, over = {}) => {
            const state = sendState(
                row(patch),
                { ...rules, ...over },
                studyRowKit,
            );

            return state.kind === 'off' ? state.reason : null;
        };

        expect(reason({ send_mode: null })).toBe('لا مراسلة');
        expect(reason({}, { recipientSet: false })).toContain(
            'المرسل إليه',
        );
        expect(
            reason({ send_mode: 'disburse' }, { canDisburse: false }),
        ).toBe('يحتاج اعتماد');
        expect(reason({ currency: null })).toContain('لا عملة');
        expect(reason({ governorate_id: null })).toBeNull();
    });

    it('prints the letter a study already has, whatever the recipient setting', () => {
        const letter = { id: 8, number: '8/2026' };

        expect(
            sendState(
                row({ correspondence: letter }),
                { ...rules, recipientSet: false },
                studyRowKit,
            ),
        ).toEqual({ kind: 'print', letter });
    });

    it('is off for a study with a letter when the viewer may not view letters', () => {
        const state = sendState(
            row({ correspondence: { id: 8, number: '8/2026' } }),
            { ...rules, canViewLetters: false },
            studyRowKit,
        );

        expect(state).toEqual({
            kind: 'off',
            reason: 'لا صلاحية عرض المراسلات',
        });
    });

    it('shows the column only to someone who may print or correspond', () => {
        expect(hasRowActions(rules)).toBe(true);
        expect(
            hasRowActions({
                ...rules,
                canPrint: false,
                canCorrespond: false,
                canUpdate: false,
                canDelete: false,
            }),
        ).toBe(false);
    });
});

describe('RowActions', () => {
    it('shows only the icons the user may use', () => {
        draw(row(), { canPrint: false });

        expect(pdf()).toBeNull();
        expect(send()).not.toBeNull();
        cleanup();

        draw(row(), { canCorrespond: false });

        expect(pdf()).not.toBeNull();
        expect(send()).toBeNull();
    });

    it('downloads the letter without opening the study or touching the selection', () => {
        draw(row());

        fireEvent.click(pdf() as HTMLElement);

        expect(fetchDownload).toHaveBeenCalledWith('/case-studies/5/letter');
        expect(inertia.router.visit).not.toHaveBeenCalled();
    });

    it('asks for the reason of the clicked study, without opening it', () => {
        const onAsk = vi.fn();
        draw(row(), {}, onAsk);

        fireEvent.click(send() as HTMLElement);

        expect(onAsk).toHaveBeenCalledWith(5);
        expect(inertia.router.visit).not.toHaveBeenCalled();
    });

    it('links a pending study to its page with the send flag', () => {
        draw(row({ send_mode: 'disburse' }));

        expect(send()?.getAttribute('href')).toBe('/case-studies/5?send=1');
    });

    it('disables the icon and keeps its reason in the title and the description', () => {
        const onAsk = vi.fn();
        draw(row({ send_mode: 'disburse' }), { canDisburse: false }, onAsk);
        const button = send() as HTMLButtonElement;

        fireEvent.click(button);

        expect(button.disabled).toBe(true);
        expect(onAsk).not.toHaveBeenCalled();
        expect(button.parentElement?.getAttribute('title')).toBe(
            'يحتاج اعتماد',
        );
        const described = button.getAttribute('aria-describedby') as string;

        expect(document.getElementById(described)?.textContent).toBe(
            'يحتاج اعتماد',
        );
    });
});

describe('RowActions edit and delete', () => {
    const pendingRow = () =>
        row({ status: { value: 'pending', label: 'قيد الانتظار' } });
    const edit = () =>
        screen.getByRole('link', { name: 'تعديل دراسة الحالة 5/2026' });
    const remove = () =>
        screen.getByRole('button', { name: 'حذف دراسة الحالة 5/2026' });

    it('draws no edit or delete icon without the permission', () => {
        draw(pendingRow(), { canUpdate: false, canDelete: false });

        expect(
            screen.queryByRole('link', { name: /^تعديل دراسة الحالة/ }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: /^حذف دراسة الحالة/ }),
        ).toBeNull();
    });

    it('links a pending study to its edit page and asks to delete it, without opening the row', () => {
        const onDelete = vi.fn();
        draw(pendingRow(), {}, vi.fn(), onDelete);

        expect(edit().getAttribute('href')).toBe('/case-studies/5/edit');

        fireEvent.click(remove());

        expect(onDelete).toHaveBeenCalledWith(5);
        expect(inertia.router.visit).not.toHaveBeenCalled();
    });

    it('edits a disbursed study, which needs the revert permission to be deleted', () => {
        const onDelete = vi.fn();
        draw(row(), {}, vi.fn(), onDelete);

        expect(edit().getAttribute('href')).toBe('/case-studies/5/edit');
        fireEvent.click(remove());
        expect(onDelete).not.toHaveBeenCalled();
        expect(remove().parentElement?.getAttribute('title')).toBe(
            'لا حذف بعد الصرف',
        );
    });

    it('lets a disbursed study be deleted once the user may revert a disbursement', () => {
        const onDelete = vi.fn();
        draw(row(), { canDeleteDisbursed: true }, vi.fn(), onDelete);

        fireEvent.click(remove());

        expect(onDelete).toHaveBeenCalledWith(5);
    });

    it('turns edit off, with the reason, for a rejected study', () => {
        draw(row({ status: { value: 'rejected', label: 'مرفوضة' } }));

        const off = screen.getByRole('button', {
            name: 'تعديل دراسة الحالة 5/2026',
        }) as HTMLButtonElement;

        expect(off.disabled).toBe(true);
        expect(off.parentElement?.getAttribute('title')).toBe(
            'لا تعديل لمرفوضة',
        );
    });

    it('lets a rejected study be deleted without the revert permission', () => {
        const onDelete = vi.fn();
        draw(
            row({ status: { value: 'rejected', label: 'مرفوضة' } }),
            {},
            vi.fn(),
            onDelete,
        );

        fireEvent.click(remove());

        expect(onDelete).toHaveBeenCalledWith(5);
    });

    it('keeps the order: print, correspondence, edit, delete', () => {
        const { container } = draw(pendingRow(), {}, vi.fn(), vi.fn());

        const names = Array.from(
            container.querySelectorAll('[data-slot="row-actions"] [aria-label]'),
        ).map((element) => element.getAttribute('aria-label'));

        expect(names).toEqual([
            'طباعة دراسة الحالة 5/2026',
            'إرسال مراسلة للدراسة 5/2026',
            'تعديل دراسة الحالة 5/2026',
            'حذف دراسة الحالة 5/2026',
        ]);
    });
});
