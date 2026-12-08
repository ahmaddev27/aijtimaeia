import { expect, test } from '@playwright/test';
import { ROLES } from '../support/accounts';
import { EMPTY_SESSION, signIn } from '../support/session';

test.use({ storageState: EMPTY_SESSION });

test.describe('auth', () => {
    test('a valid login reaches the app in RTL Arabic', async ({ page }) => {
        await signIn(page, ROLES.viewer);

        await expect(page).not.toHaveURL(/\/login/);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
    });

    test('a wrong password shows the Arabic error and stays on the login page', async ({
        page,
    }) => {
        await signIn(page, ROLES.viewer, 'a-wrong-password-value');

        await expect(page.getByText('بيانات الدخول غير صحيحة.')).toBeVisible();
        await expect(page).toHaveURL(/\/login/);
    });

    test('an unknown username is refused with the same message', async ({
        page,
    }) => {
        await signIn(page, 'e2e.no.such.user', 'a-wrong-password-value');

        await expect(page.getByText('بيانات الدخول غير صحيحة.')).toBeVisible();
    });

    test('logout ends the session', async ({ page }) => {
        await signIn(page, 'e2e.logout');
        await expect(page).not.toHaveURL(/\/login/);

        await page.locator('[data-test="sidebar-menu-button"]').click();
        await page.locator('[data-test="logout-button"]').click();
        await expect(page).toHaveURL(/\/login/);

        await page.goto('/persons');
        await expect(page).toHaveURL(/\/login/);
    });

    for (const path of [
        '/persons',
        '/case-studies',
        '/disbursements',
        '/dashboard',
    ]) {
        test(`an unauthenticated visit to ${path} goes to the login page`, async ({
            page,
        }) => {
            await page.goto(path);

            await expect(page).toHaveURL(/\/login/);
        });
    }
});
