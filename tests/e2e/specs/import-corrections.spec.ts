import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import {
    fakeNationalId,
    fakeNationalIdWithWrongDigit,
} from '../support/fake-id';
import { pickOption } from '../support/select';
import { buildXlsx } from '../support/xlsx';

const data = seed();
const XLSX =
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

test.describe('committee import: fix failed cells on the page', () => {
    test.use({ storageState: stateFile('super') });

    test('fixes a governorate and an id, checks again and imports', async ({
        page,
    }) => {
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
        const row = (id: string, governorate: string) => [
            'مستورد تجريبي',
            id,
            '',
            '',
            '',
            governorate,
            '',
            data.committees.a,
            'ذكر',
            'أعزب',
        ];

        await page.goto('/case-studies/import');
        await page.locator('#import-type').click();
        await pickOption(page, 'غير مصروفة');
        await page.locator('#import-file').setInputFiles({
            name: 'cases.xlsx',
            mimeType: XLSX,
            buffer: buildXlsx('دراسات الحالة', [
                header,
                row(fakeNationalId(), ''),
                row('', data.governorates.a),
            ]),
        });
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        await expect(page.getByText('الملف فيه أخطاء')).toBeVisible();
        await expect(
            page.getByRole('button', { name: /^استيراد \d+ دراسة$/ }),
        ).toHaveCount(0);
        await expect(
            page.getByRole('button', { name: 'إعادة الفحص' }),
        ).toHaveCount(0);

        // The governorate is chosen from the list and the id typed, both on the page: the file is not touched.
        await page
            .getByRole('group', { name: 'تصحيح المحافظة في الصف 2' })
            .filter({ visible: true })
            .getByRole('combobox')
            .click();
        await pickOption(page, data.governorates.a);
        await page
            .getByRole('textbox', { name: 'تصحيح رقم الهوية في الصف 3' })
            .filter({ visible: true })
            .fill(fakeNationalId());

        await expect(page.getByText(/غيّرت تصحيحات/)).toBeVisible();
        await page.getByRole('button', { name: 'إعادة الفحص' }).click();

        await expect(page.getByText('الملف سليم')).toBeVisible();
        await expect(page.getByText('خلايا صُحّحت (2)')).toBeVisible();

        const importButton = page.getByRole('button', {
            name: 'استيراد 2 دراسة',
        });
        await expect(importButton).toBeEnabled();
        await importButton.click();

        await expect(page.getByText('تم الاستيراد')).toBeVisible();
    });

    test('adds a row whose id the user says is right', async ({ page }) => {
        const header = [
            'الاسم الرباعي',
            'رقم الهوية',
            'المحافظة',
            'الجهة المرسلة',
            'الجنس',
            'الحالة الاجتماعية',
        ];

        await page.goto('/case-studies/import');
        await page.locator('#import-type').click();
        await pickOption(page, 'غير مصروفة');
        await page.locator('#import-file').setInputFiles({
            name: 'cases.xlsx',
            mimeType: XLSX,
            buffer: buildXlsx('دراسات الحالة', [
                header,
                [
                    'مستورد تجريبي',
                    fakeNationalIdWithWrongDigit(),
                    data.governorates.a,
                    data.committees.a,
                    'ذكر',
                    'أعزب',
                ],
            ]),
        });
        await page.getByRole('button', { name: 'فحص الملف' }).click();
        await page
            .getByRole('button', { name: /^الهوية صحيحة/ })
            .filter({ visible: true })
            .click();
        await page.getByRole('button', { name: 'إعادة الفحص' }).click();
        await page.getByRole('button', { name: 'استيراد 1 دراسة' }).click();

        await expect(page.getByText('تم الاستيراد')).toBeVisible();
    });
});

test.describe('governorate import: fix failed cells on the page', () => {
    test.use({ storageState: stateFile('staff') });

    test('fixes the housing type and saves', async ({ page }) => {
        const person = data.import_diff.portal_fix;
        const header = [
            'رقم الهوية',
            'الاسم الرباعي',
            'عدد أفراد الأسرة',
            'نوع السكن',
            'وصف الحالة',
        ];

        await page.goto('/governorate/cases/import');
        await page.locator('#import-file').setInputFiles({
            name: 'cases.xlsx',
            mimeType: XLSX,
            buffer: buildXlsx('دراسات الحالة', [
                header,
                [person.national_id, person.name, '4', 'سكن خاطئ', 'وصف'],
            ]),
        });
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        await expect(page.getByText('الملف فيه أخطاء')).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'حفظ 1 حالة' }),
        ).toHaveCount(0);

        await page
            .getByRole('group', { name: 'تصحيح نوع السكن في الصف 2' })
            .filter({ visible: true })
            .getByRole('combobox')
            .click();
        await pickOption(page, 'ملك');
        await page.getByRole('button', { name: 'إعادة الفحص' }).click();

        const save = page.getByRole('button', { name: 'حفظ 1 حالة' });
        await expect(save).toBeEnabled();
        await save.click();

        await expect(page.getByText('تمت الإضافة')).toBeVisible();
    });
});
