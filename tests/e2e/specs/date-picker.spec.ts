import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();

test.describe('date pickers (manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('picks a day from the calendar and saves it with the entry', async ({
        page,
    }) => {
        await page.goto('/budgets');
        await page
            .getByRole('link', { name: data.governorates.a })
            .first()
            .click();

        const form = page.getByRole('form', { name: 'إضافة حركة' });
        await form.locator('#budget-amount').fill('12.00');
        await form.getByRole('button', { name: 'فتح التقويم' }).click();
        await page.getByLabel('السنة', { exact: true }).selectOption('2026');
        await page.getByLabel('الشهر', { exact: true }).selectOption('1');
        await page.getByRole('button', { name: /15 شباط 2026/ }).click();

        await expect(form.locator('#budget-date')).toHaveValue('15-02-2026');
        await form.locator('#budget-note').fill('تخصيص بتاريخ من التقويم');
        await form.getByRole('button', { name: 'حفظ الحركة' }).click();

        await expect(
            page.getByText('تخصيص بتاريخ من التقويم').first(),
        ).toBeVisible();
    });

    test('filters a list by a preset period and keeps it in the URL', async ({
        page,
    }) => {
        await page.goto('/case-studies');
        await page
            .locator('button', { hasText: 'اختر الفترة' })
            .first()
            .click();
        await page.getByRole('button', { name: 'هذا الشهر' }).click();
        await page.getByRole('button', { name: 'تطبيق' }).click();

        await expect(page).toHaveURL(/date_from=\d{4}-\d{2}-01/);
        await expect(page).toHaveURL(/date_to=\d{4}-\d{2}-\d{2}/);
        await expect(
            page.locator('button', { hasText: '←' }).first(),
        ).toBeVisible();
    });

    test('applies a preset period on a phone screen', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/case-studies');
        await page.getByRole('button', { name: /^الفلاتر/ }).click();
        await page
            .locator('button', { hasText: 'اختر الفترة' })
            .first()
            .click();
        await page.getByRole('button', { name: 'هذه السنة' }).click();
        await page.getByRole('button', { name: 'تطبيق' }).click();

        await expect(page).toHaveURL(/date_from=\d{4}-01-01/);
    });
});
