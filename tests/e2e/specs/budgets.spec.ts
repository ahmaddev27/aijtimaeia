import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();

test.describe('governorate budgets (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('the report shows the seeded governorate with its currency total', async ({
        page,
    }) => {
        await page.goto('/budgets');

        await expect(
            page.getByRole('heading', { name: 'موازنات المحافظات' }).first(),
        ).toBeVisible();
        await expect(page.getByText(data.governorates.a).first()).toBeVisible();
        await expect(page.getByText('الإجمالي').first()).toBeVisible();
    });

    test('adds an allocation on the governorate page and finds it in the ledger', async ({
        page,
    }) => {
        await page.goto('/budgets');
        await page
            .getByRole('link', { name: data.governorates.a })
            .first()
            .click();

        const form = page.getByRole('form', { name: 'إضافة حركة' });
        await form.locator('#budget-amount').fill('40.50');
        await form.locator('#budget-date').fill('01-02-2026');
        await form
            .locator('#budget-note')
            .fill('تخصيص تجريبي لاختبار المتصفح');
        await form.getByRole('button', { name: 'حفظ الحركة' }).click();

        await expect(
            page.getByText('تخصيص تجريبي لاختبار المتصفح').first(),
        ).toBeVisible();
    });
});

test.describe('governorate budgets (without the permission)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('the report answers 403', async ({ page }) => {
        const response = await page.goto('/budgets');

        expect(response?.status()).toBe(403);
    });
});
