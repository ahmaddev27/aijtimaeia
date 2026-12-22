import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';
import { pickOption } from '../support/select';
import { buildXlsx } from '../support/xlsx';

const data = seed();
const XLSX =
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

test.describe.configure({ mode: 'serial' });

test.describe('committee import: a choice for every differing row', () => {
    test.use({ storageState: stateFile('super') });

    test('starts on the file data, lets the user switch to ours, and the bulk button sets the file again', async ({
        page,
    }) => {
        const person = data.import_diff.committee;
        const header = [
            'الاسم الرباعي',
            'رقم الهوية',
            'رقم الجوال',
            'المبلغ',
            'العملة',
            'المحافظة',
            'جهة الصرف',
            'الجهة المرسلة',
            'الجنس',
            'الحالة الاجتماعية',
        ];
        const row = [
            'اسم آخر في الملف',
            person.national_id,
            '',
            '',
            '',
            data.governorates.a,
            '',
            data.committees.a,
            'ذكر',
            'متزوج',
        ];

        await page.goto('/case-studies/import');
        await page.locator('#import-type').click();
        await pickOption(page, 'غير مصروفة');
        await page.locator('#import-file').setInputFiles({
            name: 'cases.xlsx',
            mimeType: XLSX,
            buffer: buildXlsx('دراسات الحالة', [header, row]),
        });
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        const card = page.getByTestId('diff-row-2');

        await expect(card).toContainText(person.name);
        await expect(card).toContainText('اسم آخر في الملف');
        await expect(
            card.getByRole('radio', { name: 'بيانات الملف' }),
        ).toBeChecked();
        await expect(
            page.getByRole('button', { name: 'استيراد 1 دراسة' }),
        ).toBeEnabled();

        await card.getByRole('radio', { name: 'بياناتنا' }).check();
        await expect(
            card.getByRole('radio', { name: 'بياناتنا' }),
        ).toBeChecked();

        await page.getByRole('button', { name: 'بيانات الملف للكل' }).click();
        await expect(
            card.getByRole('radio', { name: 'بيانات الملف' }),
        ).toBeChecked();

        await page.getByRole('button', { name: 'استيراد 1 دراسة' }).click();

        await expect(page.getByText('تم الاستيراد')).toBeVisible();
    });
});

test.describe('governorate import: a choice for every differing row', () => {
    test.use({ storageState: stateFile('staff') });

    test('bulk choice, a per-row override, and an unknown id that is skipped', async ({
        page,
    }) => {
        const person = data.import_diff.portal;
        const header = [
            'رقم الهوية',
            'الاسم الرباعي',
            'عدد أفراد الأسرة',
            'نوع السكن',
            'وصف الحالة',
        ];
        const rows = [
            [person.national_id, 'اسم آخر في الملف', '4', 'ملك', 'وصف حالة'],
            [fakeNationalId(), 'شخص خارج الهيكل', '2', 'ملك', 'وصف حالة'],
        ];

        await page.goto('/governorate/cases/import');
        await page.locator('#import-file').setInputFiles({
            name: 'cases.xlsx',
            mimeType: XLSX,
            buffer: buildXlsx('دراسات الحالة', [header, ...rows]),
        });
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        await expect(
            page.getByText('هوية غير موجودة في الهيكل: 1'),
        ).toBeVisible();
        await expect(page.getByText('اسم مختلف: 1')).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'حفظ 1 حالة' }),
        ).toBeDisabled();

        await page.getByRole('button', { name: 'بياناتنا للصفوف المختلفة' }).click();
        await expect(
            page.getByRole('button', { name: 'حفظ 1 حالة' }),
        ).toBeEnabled();

        const card = page.getByTestId('diff-row-2');

        await expect(
            card.getByRole('radio', { name: 'بيانات الملف' }),
        ).toHaveCount(0);
        await card.getByRole('radio', { name: 'بياناتنا' }).check();
        await page.getByRole('button', { name: 'حفظ 1 حالة' }).click();

        await expect(page.getByText('تمت الإضافة')).toBeVisible();
    });
});
