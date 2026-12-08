import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';

test.describe('letter settings (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('has no recipient tab and saves the signatory', async ({ page }) => {
        await page.goto('/admin/letter-settings');

        await expect(
            page.getByRole('heading', { name: 'إعدادات الكتاب' }),
        ).toBeVisible();
        await expect(
            page.getByRole('tab', { name: 'المرسل إليه' }),
        ).toHaveCount(0);
        await expect(page.getByText('المرسل إليه')).toHaveCount(0);

        await page.locator('#signatory_name').fill('موقّع تجريبي للمتصفح');
        await page.getByRole('button', { name: 'حفظ الإعدادات' }).click();
        await expect(page.getByText('تم الحفظ.')).toBeVisible();

        await page.reload();
        await expect(page.locator('#signatory_name')).toHaveValue(
            'موقّع تجريبي للمتصفح',
        );
    });
});

test.describe('letter settings without permission', () => {
    test.use({ storageState: stateFile('researcher') });

    test('the page answers 403', async ({ page }) => {
        const response = await page.goto('/admin/letter-settings');

        expect(response?.status()).toBe(403);
    });
});
