import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';

test.describe('letter settings (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('saves the signatory and the correspondence recipient', async ({
        page,
    }) => {
        await page.goto('/admin/letter-settings');

        await expect(
            page.getByRole('heading', { name: 'إعدادات الكتاب' }),
        ).toBeVisible();

        await page.locator('#signatory_name').fill('موقّع تجريبي للمتصفح');
        await page.getByRole('tab', { name: 'المراسلة' }).click();
        await page.locator('#recipient_name').fill('مرسل إليه للمتصفح');
        await page.getByRole('button', { name: 'حفظ الإعدادات' }).click();
        await expect(page.getByText('تم الحفظ.')).toBeVisible();

        // The same save again says the same words: Inertia 3 keeps equal props, the toast must still show.
        await page.getByRole('button', { name: 'حفظ الإعدادات' }).click();
        await expect(page.getByText('تم الحفظ.')).toHaveCount(2);

        await page.reload();
        await expect(page.locator('#signatory_name')).toHaveValue(
            'موقّع تجريبي للمتصفح',
        );
        await page.getByRole('tab', { name: 'المراسلة' }).click();
        await expect(page.locator('#recipient_name')).toHaveValue(
            'مرسل إليه للمتصفح',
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
