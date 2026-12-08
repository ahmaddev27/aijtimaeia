import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { findByNumber } from '../support/disbursements';

const data = seed();

test.describe('approval (disbursement approver)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('approver') });

    test('disburses a pending study after confirming the amount and currency', async ({
        page,
    }) => {
        const card = await findByNumber(
            page,
            data.case_studies.disburse.number,
        );

        await card.getByRole('button', { name: 'تم الصرف' }).click();
        await page.locator('#disburse-amount').fill('150');
        await page.locator('#disburse-currency').click();
        await page.getByRole('option', { name: 'دولار' }).click();
        await page
            .getByRole('button', { name: 'تأكيد الصرف', exact: true })
            .click();

        await expect(page.getByText('تم تأكيد الصرف.').first()).toBeVisible();
        await expect(card.getByText('تم الصرف').first()).toBeVisible();
    });

    test('the confirmation refuses an empty amount', async ({ page }) => {
        const card = await findByNumber(page, data.case_studies.reject.number);

        await card.getByRole('button', { name: 'تم الصرف' }).click();
        await page
            .getByRole('button', { name: 'تأكيد الصرف', exact: true })
            .click();

        await expect(page.getByText('المبلغ مطلوب.')).toBeVisible();
    });

    test('rejecting requires a reason', async ({ page }) => {
        const card = await findByNumber(page, data.case_studies.reject.number);

        await card.getByRole('button', { name: 'رفض', exact: true }).click();
        await page.getByRole('button', { name: 'رفض الدراسة' }).click();
        await expect(page.getByText('سبب الرفض مطلوب')).toBeVisible();

        await page.getByLabel('سبب الرفض').fill('سبب رفض تجريبي');
        await page.getByRole('button', { name: 'رفض الدراسة' }).click();

        await expect(page.getByText('تم رفض الدراسة.').first()).toBeVisible();
    });

    test('has no revert button for a disbursed study', async ({ page }) => {
        const card = await findByNumber(page, data.case_studies.revert.number);

        await expect(card.getByText('تم الصرف').first()).toBeVisible();
        await expect(card.getByRole('button', { name: 'تراجع' })).toHaveCount(
            0,
        );
    });
});

test.describe('revert is admin only', () => {
    test.use({ storageState: stateFile('manager') });

    test('an admin reverts a disbursed study with a reason', async ({
        page,
    }) => {
        const card = await findByNumber(page, data.case_studies.revert.number);

        await card.getByRole('button', { name: 'تراجع' }).click();
        await page.getByRole('button', { name: 'تأكيد التراجع' }).click();
        await expect(page.getByText('سبب التراجع مطلوب')).toBeVisible();

        await page.getByLabel('سبب التراجع').fill('سبب تراجع تجريبي');
        await page.getByRole('button', { name: 'تأكيد التراجع' }).click();

        await expect(
            page.getByText('تم التراجع، والدراسة الآن قيد الانتظار.').first(),
        ).toBeVisible();
    });
});

test.describe('approval without permission', () => {
    test.use({ storageState: stateFile('researcher') });

    test('the approval screen answers 403', async ({ page }) => {
        const response = await page.goto('/disbursements');

        expect(response?.status()).toBe(403);
    });
});
