import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();
const PORTAL = /\/governorate\/member-requests/;
const HOME = /\/governorate$/;

test.describe('governorate portal (governorate A account)', () => {
    test.use({ storageState: stateFile('staff') });

    test('the dashboard address lands on the portal home page', async ({
        page,
    }) => {
        await page.goto('/dashboard');

        await expect(page).toHaveURL(HOME);
    });

    test('the request list shows its own requests only', async ({ page }) => {
        await page.goto('/governorate/member-requests');

        await expect(page).toHaveURL(PORTAL);
        await expect(
            page.getByText(data.member_requests.a1.name).first(),
        ).toBeVisible();
        await expect(
            page.getByText(data.member_requests.a2.name).first(),
        ).toBeVisible();
        await expect(page.getByText(data.member_requests.b.name)).toHaveCount(
            0,
        );
    });

    test('the name search narrows the list', async ({ page }) => {
        await page.goto('/governorate/member-requests');

        await page
            .getByLabel('بحث بالاسم')
            .fill(data.member_requests.a2.name);

        await expect(
            page.getByText(data.member_requests.a2.name).first(),
        ).toBeVisible();
        await expect(
            page.getByText(data.member_requests.a1.name),
        ).toHaveCount(0);
    });

    test('opens the detail page of its own request', async ({ page }) => {
        const response = await page.goto(
            `/governorate/member-requests/${data.member_requests.a1.id}`,
        );

        expect(response?.status()).toBe(200);
        await expect(
            page.getByText(data.member_requests.a1.name).first(),
        ).toBeVisible();
    });

    test("another governorate's request answers 404", async ({ page }) => {
        const response = await page.goto(
            `/governorate/member-requests/${data.member_requests.b.id}`,
        );

        expect(response?.status()).toBe(404);
    });

    for (const path of [
        '/admin/users',
        '/admin/intake-tickets',
        '/external-cases',
        '/persons',
    ]) {
        test(`${path} ends on the portal`, async ({ page }) => {
            await page.goto(path);

            await expect(page).toHaveURL(HOME);
        });
    }
});

test.describe('governorate portal (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('the portal list answers 403', async ({ page }) => {
        const response = await page.goto('/governorate/member-requests');

        expect(response?.status()).toBe(403);
    });

    test('the users page has no governorate filter or field', async ({
        page,
    }) => {
        await page.goto('/admin/users/create');

        const dialog = page.getByRole('dialog');

        await expect(dialog).toBeVisible();
        await expect(dialog.getByText('المحافظة')).toHaveCount(0);
        await page.keyboard.press('Escape');
        await expect(
            page.getByText('الدور', { exact: true }).first(),
        ).toBeVisible();
        await expect(
            page.getByText('المحافظة', { exact: true }),
        ).toHaveCount(0);
    });

    test('the accounts screen lists governorate A as active and offers creation for B', async ({
        page,
    }) => {
        await page.goto('/admin/governorate-accounts');

        const rowA = page
            .getByRole('row')
            .filter({ hasText: data.governorates.a });
        const rowB = page
            .getByRole('row')
            .filter({ hasText: data.governorates.b });

        await expect(rowA).toContainText('فعّال');
        await expect(rowB).toContainText('بدون حساب');
        await rowB.getByRole('button', { name: 'إنشاء حساب' }).click();

        const dialog = page.getByRole('dialog');

        await expect(dialog).toBeVisible();
        await dialog.getByRole('button', { name: 'إلغاء' }).click();
        await expect(dialog).toHaveCount(0);
    });

    test('the administrator can generate tickets', async ({ page }) => {
        await page.goto('/admin/intake-tickets');

        await expect(
            page
                .getByRole('button', { name: 'توليد تذاكر', exact: true })
                .first(),
        ).toBeVisible();
    });
});
