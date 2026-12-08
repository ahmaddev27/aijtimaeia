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

    test('the tickets page shows only its own governorate, with generate but no quota editor', async ({
        page,
    }) => {
        const response = await page.goto('/admin/intake-tickets');

        expect(response?.status()).toBe(200);
        await expect(page.getByText(data.governorates.a).first()).toBeVisible();
        await expect(page.getByText(data.governorates.b)).toHaveCount(0);
        await expect(
            page.getByRole('button', { name: 'توليد', exact: true }).first(),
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

test.describe('the quota editor stays with the administrator', () => {
    test.use({ storageState: stateFile('manager') });

    test('the system manager still sees the quota button', async ({ page }) => {
        await page.goto('/admin/intake-tickets');

        await expect(
            page.getByRole('button', { name: 'الحصة', exact: true }).first(),
        ).toBeVisible();
    });
});
