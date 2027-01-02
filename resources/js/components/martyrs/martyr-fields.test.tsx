// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import '@/test/dom';
import { EMPTY_MARTYR } from './form-values';
import { MartyrFields } from './martyr-fields';
import type { MartyrFormValues } from './types';

const options = {
    genders: [{ value: 'male', label: 'ذكر' }],
    marital_statuses: [{ value: 'married', label: 'متزوج/ة' }],
    currencies: [{ value: 'ILS', label: 'شيكل' }],
    governorates: [{ value: '1', label: 'محافظة أولى' }],
    ranks: [{ value: 'other', label: 'أخرى' }],
    health_statuses: [{ value: 'healthy', label: 'معافى' }],
    housing_statuses: [{ value: 'resident', label: 'إقامة' }],
    info_sources: [{ value: 'family', label: 'أحد أفراد الأسرة' }],
};

function Harness({ initial }: { initial?: Partial<MartyrFormValues> }) {
    const [values, setValues] = useState({ ...EMPTY_MARTYR, ...initial });

    return (
        <MartyrFields
            identity={null}
            api={{
                values,
                errors: {},
                options,
                staff: false,
                change: (key, value) =>
                    setValues((current) => ({ ...current, [key]: value })),
            }}
        />
    );
}

const countBox = () => screen.getByLabelText('عدد الأبناء') as HTMLInputElement;
const childCards = () => screen.queryAllByRole('group', { name: /^الابن/ });
const typeCount = (value: string) =>
    fireEvent.change(countBox(), { target: { value } });
const nameOfFirstChild = () =>
    document.getElementById('martyr-children-0-full_name') as HTMLInputElement;

afterEach(cleanup);

describe('the martyr field sections', () => {
    it('come in the agreed order', () => {
        render(<Harness />);

        const titles = screen
            .getAllByRole('heading', { level: 2 })
            .map((heading) => heading.textContent);

        expect(titles).toEqual([
            'بيانات الشهيد',
            'الزوج/ة والأبناء',
            'البيانات التنظيمية',
            'الوكيل ومقدم المعلومات',
            'السكن',
        ]);
    });

    it('hide the family of a single martyr and the work of a non-employee', () => {
        render(<Harness initial={{ marital_status: 'single' }} />);

        expect(screen.queryByLabelText('عدد الأبناء')).toBeNull();
        expect(screen.queryByLabelText(/جهة العمل/)).toBeNull();
    });

    it('show the work fields of an employee', () => {
        render(<Harness initial={{ is_employed: '1' }} />);

        expect(screen.getByLabelText(/جهة العمل/)).toBeTruthy();
        expect(screen.getByLabelText(/^قيمة الراتب/)).toBeTruthy();
    });

    it('mark the empty required boxes with «ناقص»', () => {
        render(<Harness />);
        const before = screen.getAllByText('ناقص').length;

        fireEvent.change(screen.getByLabelText(/اسم الشهيد رباعياً/), {
            target: { value: 'اسم تجريبي' },
        });

        expect(screen.getAllByText('ناقص')).toHaveLength(before - 1);
    });

    it('build a card per child and keep the typed ones when the number grows', () => {
        render(<Harness />);

        typeCount('2');
        fireEvent.change(nameOfFirstChild(), {
            target: { value: 'ابن تجريبي' },
        });
        typeCount('3');

        expect(childCards()).toHaveLength(3);
        expect(nameOfFirstChild().value).toBe('ابن تجريبي');
    });

    it('drop empty rows without asking, once the box is left', () => {
        render(<Harness />);

        typeCount('3');
        typeCount('1');
        expect(childCards()).toHaveLength(3);
        fireEvent.blur(countBox());

        expect(childCards()).toHaveLength(1);
        expect(screen.queryByRole('alertdialog')).toBeNull();
    });

    it('ask before dropping a row that holds data', () => {
        render(<Harness />);

        typeCount('1');
        fireEvent.change(nameOfFirstChild(), {
            target: { value: 'ابن تجريبي' },
        });
        typeCount('0');
        fireEvent.blur(countBox());
        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));

        expect(childCards()).toHaveLength(1);
        expect(countBox().value).toBe('1');

        typeCount('0');
        fireEvent.blur(countBox());
        fireEvent.click(screen.getByRole('button', { name: 'حذف' }));

        expect(childCards()).toHaveLength(0);
    });

    it('add a spouse and ask before removing a typed one', () => {
        render(<Harness initial={{ gender: 'male' }} />);

        fireEvent.click(screen.getByRole('button', { name: 'إضافة الزوجة' }));
        fireEvent.change(
            document.getElementById(
                'martyr-spouses-0-full_name',
            ) as HTMLInputElement,
            { target: { value: 'اسم تجريبي' } },
        );
        fireEvent.click(screen.getByRole('button', { name: 'حذف الزوجة 1' }));

        expect(screen.getByRole('alertdialog')).toBeTruthy();
    });
});
