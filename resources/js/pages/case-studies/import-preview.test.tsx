// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { ImportPreview } from '@/lib/case-study-import';
import { ImportPreviewPanel } from './import-preview';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

afterEach(cleanup);

const PREVIEW: ImportPreview = {
    ok: false,
    file_errors: [],
    errors: [
        {
            row: 2,
            column: 'رقم الهوية',
            message: 'القيمة مطلوبة.',
            key: 'national_id',
            value: null,
        },
        {
            row: 3,
            column: 'المحافظة',
            message: 'الاسم غير موجود في القوائم.',
            key: 'governorate',
            value: 'مكان خاطئ',
        },
        {
            row: 4,
            column: 'الجهة المرسلة',
            message: 'القيمة مطلوبة.',
            key: 'sender',
            value: null,
        },
        {
            row: 5,
            column: null,
            message: 'هذا الشخص محذوف من السجل.',
            key: null,
            value: null,
        },
    ],
    errors_total: 4,
    warnings: [],
    warnings_total: 0,
    summary: { rows: 4, new_people: 0, known_people: 4 },
    diffs: { counts: { missing: 0, name: 0, other: 0 }, rows: [] },
    file_sha256: 'a'.repeat(64),
};

const ALLOWED = {
    governorate: ['محافظة أ', 'محافظة ب'],
    committee: ['لجنة تجريبية'],
};

function panel(corrections = {}, onCorrect = vi.fn(), data = PREVIEW) {
    render(
        <ImportPreviewPanel
            preview={data}
            correcting={{ allowed: ALLOWED, corrections, onCorrect }}
        />,
    );

    return onCorrect;
}

describe('ImportPreviewPanel fields to fix the failed cells', () => {
    it('shows no field when the page does not offer corrections', () => {
        render(<ImportPreviewPanel preview={PREVIEW} />);

        expect(screen.queryAllByLabelText(/^تصحيح/)).toHaveLength(0);
        expect(screen.queryAllByRole('group')).toHaveLength(0);
    });

    it('offers a numeric text field for an id and reports the typing', () => {
        const onCorrect = panel();
        const [field] = screen.getAllByLabelText('تصحيح رقم الهوية في الصف 2');

        expect(field.getAttribute('inputmode')).toBe('numeric');

        fireEvent.change(field, { target: { value: '123' } });

        expect(onCorrect).toHaveBeenCalledWith(2, 'national_id', '123');
    });

    it('offers a list for a list column', () => {
        panel();

        expect(
            screen.getAllByRole('group', { name: 'تصحيح المحافظة في الصف 3' }),
        ).not.toHaveLength(0);
    });

    it('shows the value the check read, and then what the user typed', () => {
        panel({ 4: { sender: 'جهة كتبها المستخدم' } });

        const label = 'تصحيح الجهة المرسلة في الصف 4';
        const [typed] = screen.getAllByLabelText(label);

        expect((typed as HTMLInputElement).value).toBe('جهة كتبها المستخدم');
        expect(screen.getAllByText('مكان خاطئ').length).toBeGreaterThan(0);
    });

    it('suggests the committees for the sender', () => {
        const { baseElement } = render(
            <ImportPreviewPanel
                preview={PREVIEW}
                correcting={{
                    allowed: ALLOWED,
                    corrections: {},
                    onCorrect: vi.fn(),
                }}
            />,
        );
        const options = [
            ...baseElement.querySelectorAll('datalist option'),
        ].map((option) => option.getAttribute('value'));

        expect(options).toContain('لجنة تجريبية');
    });

    it('leaves a row-level error without a field', () => {
        panel();

        expect(screen.queryAllByLabelText(/في الصف 5$/)).toHaveLength(0);
        const message = screen.getAllByText('هذا الشخص محذوف من السجل.');

        expect(message.length).toBeGreaterThan(0);
    });

    it('keeps a corrected cell listed after it passes the check', () => {
        const passed: ImportPreview = {
            ...PREVIEW,
            ok: true,
            errors: [],
            errors_total: 0,
            corrected: [
                {
                    row: 3,
                    key: 'governorate',
                    column: 'المحافظة',
                    value: 'محافظة أ',
                },
            ],
        };

        panel({}, vi.fn(), passed);

        expect(screen.getByText('خلايا صُحّحت (1)')).toBeTruthy();
        expect(
            screen.getAllByRole('group', { name: 'تصحيح المحافظة في الصف 3' }),
        ).toHaveLength(1);
    });

    it('claims no pass when the list of errors was cut short', () => {
        const cut: ImportPreview = {
            ...PREVIEW,
            errors: [],
            errors_total: 40,
            corrected: [
                {
                    row: 3,
                    key: 'governorate',
                    column: 'المحافظة',
                    value: 'محافظة أ',
                },
            ],
        };

        panel({}, vi.fn(), cut);

        expect(screen.getByText('خلايا عدّلتها (1)')).toBeTruthy();
        expect(screen.queryByText('خلايا صُحّحت (1)')).toBeNull();
    });
});
