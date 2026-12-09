import { describe, expect, it } from 'vitest';
import {
    REPORT_COLUMNS,
    REPORT_TONES,
    cellClass,
    parseLineKey,
    reportTitle,
} from './report-style';

describe('cellClass', () => {
    it('colours the monthly column blue and other amounts orange', () => {
        expect(cellClass('monthly', { total: false, amount: '5' })).toContain(
            'bg-[#DAEEF3]',
        );
        expect(cellClass('carried', { total: false, amount: '5' })).toContain(
            'bg-[#FCE4D6]',
        );
    });

    it('turns a zero spent or remaining amount orange text only', () => {
        const zero = cellClass('spent', { total: false, amount: '0.00' });

        expect(zero).toContain(REPORT_TONES.zero);
        expect(zero).toContain('bg-[#FCE4D6]');
        expect(
            cellClass('remaining', { total: false, amount: '0' }),
        ).toContain(REPORT_TONES.zero);
    });

    it('leaves other zeros and non-zero amounts alone', () => {
        expect(cellClass('extra', { total: false, amount: '0' })).not.toContain(
            REPORT_TONES.zero,
        );
        expect(
            cellClass('spent', { total: false, amount: '10' }),
        ).not.toContain(REPORT_TONES.zero);
    });

    it('styles the total row bold with a green remaining cell', () => {
        const remaining = cellClass('remaining', { total: true, amount: '9' });

        expect(remaining).toContain('bg-[#E2EFDA]');
        expect(remaining).toContain('font-bold');
        expect(cellClass('carried', { total: true })).toContain('bg-[#FCE4D6]');
        expect(cellClass('spent', { total: true })).toContain('bg-white');
    });
});

describe('parseLineKey', () => {
    it('reads governorate and fund keys', () => {
        expect(parseLineKey('g3')).toEqual({ kind: 'governorate', id: 3 });
        expect(parseLineKey('f2')).toEqual({ kind: 'fund', id: 2 });
    });

    it('rejects anything else', () => {
        expect(parseLineKey('total')).toBeNull();
        expect(parseLineKey('g')).toBeNull();
    });
});

describe('report layout', () => {
    it('has the eight columns in order', () => {
        expect(REPORT_COLUMNS.map((c) => c.title)).toEqual([
            'الرقم',
            'المحافظة',
            'المبلغ المصروف',
            'المبلغ الشهري',
            'مبلغ مرحّل',
            'المبلغ المتوفر',
            'رصيد إضافي',
            'المبلغ المتبقي',
        ]);
    });

    it('builds the title line', () => {
        expect(reportTitle('شيكل', 'آذار', 2026)).toBe(
            'جميع البنود المالية بعملة شيكل لموازنة شهر آذار لعام 2026',
        );
    });
});
