import { expect, test } from '@playwright/test';
import { ROLES, stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();

test.describe('governorate staff role (system manager finds them)', () => {
    test.use({ storageState: stateFile('manager') });

    test('the role filter lists only holders of the ready role', async ({
        page,
    }) => {
        await page.goto('/admin/users?role=governorate_staff');

        // The table row and the mobile card both hold the username, so the first match is enough.
        await expect(page.getByText(ROLES.staff).first()).toBeVisible();
        await expect(page.getByText(ROLES.gov_a)).toHaveCount(0);
        await expect(page.getByText(ROLES.researcher)).toHaveCount(0);
    });

    test('the filter bar offers the governorate filter', async ({ page }) => {
        await page.goto('/admin/users');

        await expect(
            page.getByText('المحافظة', { exact: true }).first(),
        ).toBeVisible();
        await expect(
            page.getByText('الدور', { exact: true }).first(),
        ).toBeVisible();
    });
});

test.describe('governorate staff role (governorate A user)', () => {
    test.use({ storageState: stateFile('staff') });

    test('opens its own governorate case and the decision is allowed', async ({
        page,
    }) => {
        const response = await page.goto(
            `/external-cases/${data.external_cases.a.id}`,
        );

        expect(response?.status()).toBe(200);
    });

    test("another governorate's case answers 403", async ({ page }) => {
        const response = await page.goto(
            `/external-cases/${data.external_cases.b.id}`,
        );

        expect(response?.status()).toBe(403);
    });

    test('the admin users list answers 403', async ({ page }) => {
        const response = await page.goto('/admin/users');

        expect(response?.status()).toBe(403);
    });
});

test.describe('governorate staff intake (tickets and the switch)', () => {
    test.use({ storageState: stateFile('staff') });

    test('the tickets page shows only its own governorate, with generate but no separate quota step', async ({
        page,
    }) => {
        const response = await page.goto('/admin/intake-tickets');

        expect(response?.status()).toBe(200);
        await expect(page.getByText(data.governorates.a).first()).toBeVisible();
        await expect(page.getByText(data.governorates.b)).toHaveCount(0);
        await expect(
            page.getByRole('button', { name: 'توليد تذاكر' }).first(),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'الحصة', exact: true }),
        ).toHaveCount(0);
    });

    test('the request switch lists only its own governorate', async ({
        page,
    }) => {
        const response = await page.goto('/admin/member-intake');

        expect(response?.status()).toBe(200);
        await expect(page.getByText(data.governorates.a).first()).toBeVisible();
        await expect(page.getByText(data.governorates.b)).toHaveCount(0);
    });
});

test.describe('one generation step, a history by date and the usage of each governorate', () => {
    test.use({ storageState: stateFile('manager') });

    test('has no quota button, generates a batch and lists it in the history', async ({
        page,
    }) => {
        await page.goto('/admin/intake-tickets');

        await expect(
            page.getByRole('button', { name: 'الحصة', exact: true }),
        ).toHaveCount(0);
        await expect(page.getByText(/المستعملة/).first()).toBeVisible();

        await page
            .getByRole('button', { name: 'توليد تذاكر' })
            .first()
            .click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel('عدد التذاكر').fill('2');
        await dialog
            .getByRole('button', { name: 'توليد', exact: true })
            .click();
        await expect(
            dialog.getByRole('button', { name: 'نسخ الكل' }),
        ).toBeVisible();
        await dialog.getByRole('button', { name: 'تم', exact: true }).click();

        await expect(
            page.getByRole('heading', { name: 'سجل التوليد، الأحدث أولاً' }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'عرض التذاكر' }).first(),
        ).toBeVisible();
    });

    test('opens the tickets of one batch from the history', async ({
        page,
    }) => {
        await page.goto('/admin/intake-tickets');

        await page
            .getByRole('button', { name: 'عرض التذاكر' })
            .first()
            .click();

        await expect(page.getByText('تذاكر دفعة واحدة فقط')).toBeVisible();
    });
});
