// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { ClickableRow } from '@/components/list-table';
import { TooltipProvider } from '@/components/ui/tooltip';
import { fetchDownload } from '@/lib/download';
import { inertia, resetInertia } from '@/test/inertia';
import { RowActions, hasRowActions, sendState } from './row-actions';
import type { ActionRow, RowActionRules } from './row-actions';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/case-studies', () => ({
    letter: (id: number) => ({ url: `/case-studies/${id}/letter` }),
    show: (id: number, options?: { query?: Record<string, number> }) => ({
        url: `/case-studies/${id}${options?.query ? '?send=1' : ''}`,
    }),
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
    canDisburse: true,
    recipientSet: true,
    notes: { needs_approval: 'يحتاج اعتماد', not_eligible: 'لا مراسلة' },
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
                                onAsk={onAsk}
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
    screen.queryByRole('button', { name: 'تحميل كتاب الدراسة 5/2026 PDF' });

describe('sendState', () => {
    it('asks here for a disbursed study with a governorate and a currency', () => {
        expect(sendState(row(), rules)).toEqual({ kind: 'ask' });
    });

    it('sends a pending study to its page when the viewer may disburse', () => {
        expect(sendState(row({ send_mode: 'disburse' }), rules)).toEqual({
            kind: 'visit',
        });
    });

    it('is off, with the reason, for each case that cannot get a letter', () => {
        const reason = (patch: Partial<ActionRow>, over = {}) => {
            const state = sendState(row(patch), { ...rules, ...over });

            return state.kind === 'off' ? state.reason : null;
        };

        expect(reason({ send_mode: null })).toBe('لا مراسلة');
        expect(reason({}, { recipientSet: false })).toContain(
            'المرسل إليه',
        );
        expect(
            reason({ send_mode: 'disburse' }, { canDisburse: false }),
        ).toBe('يحتاج اعتماد');
        expect(reason({ governorate_id: null })).toContain('لا محافظة');
    });

    it('shows the column only to someone who may print or correspond', () => {
        expect(hasRowActions(rules)).toBe(true);
        expect(
            hasRowActions({
                ...rules,
                canPrint: false,
                canCorrespond: false,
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
