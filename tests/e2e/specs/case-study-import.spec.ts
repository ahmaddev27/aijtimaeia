import type { Page } from '@playwright/test';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';
import { pickOption } from '../support/select';
import { buildXlsx } from '../support/xlsx';

const data = seed();
const HEADERS = [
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
    governorate: string,
    sender: string,
    money: [string, string] = ['', ''],
): string[] {
    return [
        'مستورد تجريبي',
        nationalId,
        '',
        money[0],
        money[1],
        governorate,
        '',
        sender,
        'ذكر',
        'أعزب',
    ];
}

async function chooseType(page: Page, label: string) {
    await page.locator('#import-type').click();
    await pickOption(page, label);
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
        await chooseType(page, 'غير مصروفة');
        await expect(page.locator('#import-disbursed-on')).toHaveCount(0);
        await page
            .locator('#import-file')
            .setInputFiles(
                workbook([
                    fakeRow(
                        fakeNationalId(),
                        data.governorates.a,
                        data.committees.a,
                    ),
                    fakeRow(
                        fakeNationalId(),
                        data.governorates.a,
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

    test('imports a disbursed file on the chosen day', async ({ page }) => {
        await page.goto('/case-studies/import');
        await chooseType(page, 'تم الصرف');
        await expect(page.locator('#import-disbursed-on')).toBeVisible();
        await page
            .locator('#import-file')
            .setInputFiles(
                workbook([
                    fakeRow(
                        fakeNationalId(),
                        data.governorates.a,
                        data.committees.a,
                        ['150', 'شيكل'],
                    ),
                ]),
            );
        await page.getByRole('button', { name: 'فحص الملف' }).click();

        const importButton = page.getByRole('button', {
            name: 'استيراد 1 دراسة',
        });
        await expect(importButton).toBeEnabled();
        await importButton.click();
        await expect(page.getByText('تم الاستيراد')).toBeVisible();
    });

    test('refuses the same names twice in one month and leaves them out together', async ({
        page,
    }) => {
        const row = () =>
            fakeRow(fakeNationalId(), data.governorates.a, data.committees.a);
        const repeated = [row(), row()];
        const check = async (rows: string[][]) => {
            await page.goto('/case-studies/import');
            await chooseType(page, 'غير مصروفة');
            await page.locator('#import-file').setInputFiles(workbook(rows));
            await page.getByRole('button', { name: 'فحص الملف' }).click();
        };

        await check(repeated);
        await page.getByRole('button', { name: 'استيراد 2 دراسة' }).click();
        await expect(page.getByText('تم الاستيراد')).toBeVisible();

        await check([...repeated, row()]);
        await expect(
            page.getByText('ولا يتكرر الاسم في الشهر نفسه').first(),
        ).toBeVisible();
        await page
            .getByRole('button', { name: 'استثناء كل الصفوف الخاطئة (2)' })
            .click();
        await page.getByRole('button', { name: 'إعادة الفحص' }).click();
        await expect(
            page.getByRole('button', { name: 'استيراد 1 دراسة' }),
        ).toBeEnabled();
    });

    test('shows a per-row error and keeps the import button away', async ({
        page,
    }) => {
        await page.goto('/case-studies/import');
        await chooseType(page, 'غير مصروفة');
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
            errors.getByRole('cell', { name: 'المحافظة', exact: true }),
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
