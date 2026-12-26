import type { Page } from '@playwright/test';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';
import { buildXlsx } from '../support/xlsx';

const data = seed();

const NEW_NAME = 'شادي مأمون السنديان';

/** Three names: one the registry holds under this ID, one that only looks like a record, one unknown. */
async function preview(page: Page) {
    const { known, near } = data.saved_lists;

    await page.goto('/saved-lists/create');
    await page.getByLabel('نوع الكشف').click();
    await page.getByRole('option', { name: 'شهداء' }).click();
    await page.getByLabel('ملف Excel').setInputFiles({
        name: 'list.xlsx',
        mimeType:
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        buffer: buildXlsx('الكشف', [
            ['الاسم', 'رقم الهوية', 'تاريخ الاستشهاد'],
            [known.name, known.national_id, '2024-03-05'],
            [near.name, '', ''],
            [NEW_NAME, fakeNationalId(), ''],
        ]),
    });
    await page.getByRole('button', { name: 'فحص الأسماء' }).click();
    await expect(
        page.getByRole('heading', { name: 'نتيجة الفحص' }),
    ).toBeVisible();
}

const overflow = (page: Page) =>
    page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );

test.describe('saved lists (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('previews at 360px without scrolling sideways', async ({ page }) => {
        await page.setViewportSize({ width: 360, height: 740 });
        await preview(page);

        expect(await overflow(page)).toBeLessThanOrEqual(0);
    });

    test('saves a list, confirms a row and marks the person', async ({
        page,
    }) => {
        const { known, near } = data.saved_lists;
        const listName = `كشف المتصفح ${Date.now()}`;

        await preview(page);
        await page.getByLabel('اسم الكشف').fill(listName);
        await page.getByRole('button', { name: 'حفظ الكشف' }).click();
        const dialog = page.getByRole('alertdialog');
        await expect(dialog).toContainText(
            'سيُضاف إلى الهيكل: 1. سيُربط بسجلات موجودة: 1. سيبقى بانتظار التأكيد: 1.',
        );
        await dialog
            .getByRole('button', { name: 'حفظ وإضافة 1 إلى الهيكل' })
            .click();
        await expect(page).toHaveURL(/\/saved-lists\/\d+$/);
        await expect(
            page.getByRole('heading', { name: listName }),
        ).toBeVisible();

        await page.setViewportSize({ width: 360, height: 740 });
        await page.getByRole('button', { name: 'تأكيد، السطر 3' }).click();
        const choose = page.getByRole('button', {
            name: `هذا هو: ${near.name}`,
        });
        await expect(choose).toBeVisible();
        expect(await overflow(page)).toBeLessThanOrEqual(0);
        await choose.click();
        await expect(
            page.getByRole('button', { name: 'تأكيد، السطر 3' }),
        ).toBeHidden();
        expect(await overflow(page)).toBeLessThanOrEqual(0);

        await page.goto(`/persons/${known.id}`);
        await expect(page.getByText('شهيد', { exact: true })).toBeVisible();
        await expect(page.getByText('05-03-2024').first()).toBeVisible();

        await page.goto(`/case-studies/create?person=${known.id}`);
        await expect(page.getByText('صاحب هذا الملف مسجل شهيداً')).toBeVisible();
    });
});

test.describe('saved lists without the permission (viewer)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('answers 403', async ({ page }) => {
        const response = await page.goto('/saved-lists');

        expect(response?.status()).toBe(403);
    });
});
