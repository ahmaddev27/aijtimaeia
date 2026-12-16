// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { fetchDownload } from '@/lib/download';
import { MonthlySheetDialog } from './monthly-sheet-dialog';
import type { SheetOptions } from './monthly-sheet-dialog';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/lib/date-input', () => ({ todayIso: () => '2026-12-15' }));
vi.mock('@/lib/download', () => ({
    fetchDownload: vi.fn(),
    saveBlob: vi.fn(),
}));
vi.mock('@/routes/exports', () => ({
    download: {
        url: (params: { type: string }, options: { query: Record<string, string> }) =>
            `/exports/${params.type}?${new URLSearchParams(options.query)}`,
    },
}));

const options: SheetOptions = {
    statuses: [
        { value: 'pending', label: 'قيد الانتظار' },
        { value: 'disbursed', label: 'تم الصرف' },
    ],
    governorates: [{ id: 4, name: 'محافظة السهل' }],
    committees: [{ id: 2, name: 'لجنة الاختبار' }],
    sheet_bases: {
        '': 'تاريخ الكتاب',
        pending: 'تاريخ الكتاب',
        disbursed: 'تاريخ الصرف',
        rejected: 'تاريخ الرفض',
    },
};

const show = (filters: Record<string, string | number> = {}) =>
    render(
        <MonthlySheetDialog
            open
            onOpenChange={() => {}}
            options={options}
            filters={filters}
        />,
    );

beforeEach(() => {
    vi.mocked(fetchDownload).mockResolvedValue({
        ok: true,
        blob: new Blob(['x']),
        filename: 'a.xlsx',
    });
});
afterEach(cleanup);

describe('MonthlySheetDialog', () => {
    it('says the letter date decides the month and names the four columns', () => {
        show();

        const note = screen.getByTestId('sheet-note').textContent ?? '';

        expect(note).toContain('تاريخ الكتاب');
        expect(note).toContain(
            'الاسم ورقم الهوية ورقم الجوال والمحافظة والقاطع والمنطقة والمهمة والمبلغ والعملة واليوم والتاريخ والجهة المرسلة فقط',
        );
    });

    it('starts from the page status and reads the disbursement date for it', () => {
        show({ status: 'disbursed' });

        expect(screen.getByTestId('sheet-note').textContent).toContain(
            'تاريخ الصرف',
        );
    });

    it('downloads the current month with the page filters', () => {
        show({ status: 'disbursed', governorate_id: 4, sender: 'other' });

        fireEvent.click(screen.getByRole('button', { name: /تنزيل الكشف/ }));

        expect(fetchDownload).toHaveBeenCalledWith(
            '/exports/case_study_contact_sheet?month=2026-12&status=disbursed&governorate_id=4&sender=other',
        );
    });
});
