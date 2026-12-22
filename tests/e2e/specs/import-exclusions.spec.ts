import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';
import { pickOption } from '../support/select';
import { buildXlsx } from '../support/xlsx';

const data = seed();
const XLSX =
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

test.describe('committee import: exclude a failing row', () => {
    test.use({ storageState: stateFile('super') });

    test('leaves out the row it cannot fix, checks again and imports the rest', async ({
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
        const row = (id: string) => [
            'مستورد تجريبي',
            id,
            '',
            '',
            '',
            data.governorates.a,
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
                row(fakeNationalId()),
                row(''),
            ]),
        });
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        await expect(page.getByText('الملف فيه أخطاء')).toBeVisible();
        const exclude = page
            .getByRole('button', { name: 'استثناء الصف 3' })
            .filter({ visible: true });
        await exclude.click();

        // The row moves to its own list, and the save waits for a new check.
        await expect(page.getByText('صفوف مستثناة (1)')).toBeVisible();
        await expect(page.getByText(/غيّرت تصحيحات/)).toBeVisible();

        // Bringing it back makes the last check current again, and leaving it out again is a change once more.
        await page.getByRole('button', { name: 'إرجاع الصف 3' }).click();
        await expect(page.getByText(/غيّرت تصحيحات/)).toHaveCount(0);
        await exclude.click();

        await page.getByRole('button', { name: 'إعادة الفحص' }).click();

        await expect(page.getByText('الملف سليم')).toBeVisible();
        const importButton = page.getByRole('button', {
            name: 'استيراد 1 دراسة',
        });
        await expect(importButton).toBeEnabled();

        // Bringing a row back after a passing check makes that check stale: the save is off until it is made again.
        await page.getByRole('button', { name: 'إرجاع الصف 3' }).click();
        await expect(importButton).toBeDisabled();
        await page.getByRole('button', { name: 'إعادة الفحص' }).click();
        await expect(page.getByText('الملف فيه أخطاء')).toBeVisible();
        await exclude.click();
        await page.getByRole('button', { name: 'إعادة الفحص' }).click();
        await expect(page.getByText('الملف سليم')).toBeVisible();
        await expect(importButton).toBeEnabled();
        await importButton.click();

        await expect(page.getByText('تم الاستيراد')).toBeVisible();
        await expect(page.getByText(/استُثني 1 صف: 3/)).toBeVisible();
    });
});

test.describe('governorate import: exclude a failing row', () => {
    test.use({ storageState: stateFile('staff') });

    test('leaves out the row it cannot fix and saves the rest', async ({
        page,
    }) => {
        const person = data.import_diff.portal_exclude;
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
                [person.national_id, person.name, '4', 'ملك', 'وصف'],
                [fakeNationalId(), 'اسم تجريبي', '4', 'سكن خاطئ', 'وصف'],
            ]),
        });
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        await expect(page.getByText('الملف فيه أخطاء')).toBeVisible();
        await page
            .getByRole('button', { name: 'استثناء الصف 3' })
            .filter({ visible: true })
            .click();
        await expect(page.getByText('صفوف مستثناة (1)')).toBeVisible();
        await page.getByRole('button', { name: 'إعادة الفحص' }).click();

        const save = page.getByRole('button', { name: 'حفظ 1 حالة' });
        await expect(save).toBeEnabled();
        await save.click();

        await expect(page.getByText('تمت الإضافة')).toBeVisible();
        await expect(page.getByText(/استُثني 1 صف: 3/)).toBeVisible();
    });
});
