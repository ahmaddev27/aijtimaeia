import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';

test.describe('dashboard cards open their lists (manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('the pending card opens the approval queue', async ({ page }) => {
        await page.goto('/dashboard');
        await page
            .getByRole('link', { name: 'عرض الدراسات قيد الانتظار' })
            .click();

        await expect(page).toHaveURL(/\/disbursements\/pending$/);
    });

    test('the studies-this-month card opens the list on the creation date, with the filter showing', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        await page.getByRole('link', { name: 'عرض دراسات هذا الشهر' }).click();

        await expect(page).toHaveURL(/\/case-studies\?/);
        await expect(page).toHaveURL(/date_basis=created_at/);
        await expect(page).toHaveURL(/date_from=\d{4}-\d{2}-01/);
        await expect(page.getByText('الفترة حسب').first()).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'مسح', exact: true }).first(),
        ).toBeVisible();
    });

    test('the rejected card opens the rejected studies on the rejection date', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        await page
            .getByRole('link', { name: 'عرض المرفوض هذا الشهر', exact: true })
            .click();

        await expect(page).toHaveURL(/status=rejected/);
        await expect(page).toHaveURL(/date_basis=rejected_at/);
    });

    test('the structure card opens the persons search', async ({ page }) => {
        await page.goto('/dashboard');
        await page.getByRole('link', { name: 'عرض قائمة الهيكل' }).click();

        await expect(page).toHaveURL(/\/persons$/);
    });
});

test.describe('a card without its list permission stays a plain card (reports viewer)', () => {
    test.use({ storageState: stateFile('reports') });

    test('shows the numbers but no link to the studies list', async ({
        page,
    }) => {
        await page.goto('/dashboard');

        await expect(page.getByText('المرفوض هذا الشهر')).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'عرض المرفوض هذا الشهر', exact: true }),
        ).toHaveCount(0);
    });
});
