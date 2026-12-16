import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';
import { buildXlsx } from '../support/xlsx';

const data = seed();
const HEADERS = [
    'رقم الهوية',
    'الاسم الرباعي',
    'الجنس',
    'الحالة الاجتماعية',
    'عدد أفراد الأسرة',
    'نوع السكن',
    'وصف الحالة',
    'الجهة المرسلة',
];

function workbook(rows: string[][]) {
    return {
        name: 'cases.xlsx',
        mimeType:
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        buffer: buildXlsx('دراسات الحالة', [HEADERS, ...rows]),
    };
}

function fakeRow(
    nationalId: string,
    description: string,
    sender: string,
): string[] {
    return [
        nationalId,
        'مستورد تجريبي',
        'ذكر',
        'أعزب',
        '3',
        'ملك',
        description,
        sender,
    ];
}

test.describe('case study import (super admin)', () => {
    test.use({ storageState: stateFile('super') });

    test('checks a fake file, imports it and opens the import in the list', async ({
        page,
    }) => {
        await page.goto('/case-studies');
        await page
            .getByRole('link', { name: /^استيراد/ })
            .first()
            .click();
        await expect(page).toHaveURL(/\/case-studies\/import$/);

        await expect(page.locator('#sender')).toHaveCount(0);
        await page
            .locator('#import-file')
            .setInputFiles(
                workbook([
                    fakeRow(
                        fakeNationalId(),
                        'وصف استيراد أول',
                        data.committees.a,
                    ),
                    fakeRow(
                        fakeNationalId(),
                        'وصف استيراد ثان',
                        'جهة خارجية تجريبية',
                    ),
                ]),
            );
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        const senders = page.locator('section', {
            hasText: 'كيف فُهمت',
        });

        await expect(
            senders.getByRole('cell', { name: 'لجنة', exact: true }),
        ).toBeVisible();
        await expect(
            senders.getByRole('cell', { name: 'جهة أخرى', exact: true }),
        ).toBeVisible();

        const importButton = page.getByRole('button', {
            name: 'استيراد 2 دراسة',
        });
        await expect(importButton).toBeEnabled();
        await importButton.click();

        await expect(page.getByText('تم الاستيراد')).toBeVisible();
        await page
            .getByRole('link', { name: 'عرض دراسات هذا الاستيراد' })
            .click();
        await expect(page).toHaveURL(/import_id=\d+/);
        await expect(page.getByText('قيد الانتظار').first()).toBeVisible();
    });

    test('shows a per-row error and keeps the import button away', async ({
        page,
    }) => {
        await page.goto('/case-studies/import');
        await page
            .locator('#import-file')
            .setInputFiles(
                workbook([fakeRow(fakeNationalId(), '', data.committees.a)]),
            );
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        const errors = page.locator('section', {
            hasText: 'أخطاء تمنع الاستيراد',
        });

        await expect(
            errors.getByRole('cell', { name: 'وصف الحالة', exact: true }),
        ).toBeVisible();
        await expect(
            errors.getByRole('cell', { name: 'القيمة مطلوبة.', exact: true }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: /^استيراد \d+ دراسة$/ }),
        ).toHaveCount(0);
    });
});

test.describe('case study import without the permission (manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('has no entry button and the page answers 403', async ({ page }) => {
        await page.goto('/case-studies');
        await expect(
            page.getByRole('link', { name: /^استيراد/ }),
        ).toHaveCount(0);

        const response = await page.goto('/case-studies/import');
        expect(response?.status()).toBe(403);
    });
});
