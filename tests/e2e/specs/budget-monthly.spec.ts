import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { findByNumber, findExternalByNumber } from '../support/disbursements';
import { pickOption } from '../support/select';

const data = seed();

/** The cells of a report row by the line's name: spent, monthly, carried, available, extra, remaining (after number and name). */
async function rowCells(page: Page, name: string): Promise<string[]> {
    const row = page
        .getByRole('table', { name: 'جدول الموازنة الشهرية' })
        .getByRole('row')
        .filter({ hasText: name })
        .first();

    return (await row.getByRole('cell').allInnerTexts()).slice(2);
}

function nextMonthUrl(): string {
    const now = new Date();
    const next = new Date(now.getFullYear(), now.getMonth() + 1, 1);

    return `/budgets?year=${next.getFullYear()}&month=${next.getMonth() + 1}`;
}

async function chooseFund(dialog: Locator, page: Page, fund: string) {
    await dialog.locator('#disburse-fund').click();
    await pickOption(page, fund);
}

test.describe('monthly budget (system manager)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('manager') });

    test('M1: the grid saves the written lines and asks a reason to change one', async ({
        page,
    }) => {
        await page.goto('/budgets/monthly');

        const form = page.getByRole('form', { name: 'موازنة شهر' });
        const line = form.getByLabel(data.governorates.b, { exact: true });

        await line.fill('250');
        await form.getByRole('button', { name: 'حفظ الموازنة' }).click();

        await expect(page.getByText('حُفظت موازنة الشهر.').first()).toBeVisible();

        await line.fill('275');
        await form.getByRole('button', { name: 'حفظ الموازنة' }).click();

        await expect(
            page.getByText('سبب التعديل مطلوب').first(),
        ).toBeVisible();

        await form.getByLabel('سبب التعديل').fill('تعديل تجريبي لاختبار المتصفح');
        await form.getByRole('button', { name: 'حفظ الموازنة' }).click();

        await expect(page.getByText('حُفظت موازنة الشهر.').first()).toBeVisible();
    });

    test('M2: the next month starts from the carried-over balance', async ({
        page,
    }) => {
        await page.goto(nextMonthUrl());

        const cells = await rowCells(page, data.budget.fund);

        // monthly 400 less the 30 the seeded study spent is carried, with no monthly amount written yet.
        expect(cells[1]).toContain('0.00');
        expect(cells[2]).toContain('370.00');
        expect(cells[3]).toContain('370.00');
    });

    test('M3: a study is charged to a fund and a humanitarian case to its governorate', async ({
        page,
    }) => {
        const card = await findByNumber(page, data.budget.study_fund.number);

        await card.getByRole('button', { name: 'تم الصرف' }).click();

        const dialog = page.getByRole('dialog', { name: 'تأكيد الصرف' });

        await dialog.locator('#disburse-amount').fill('20');
        await dialog.locator('#disburse-currency').click();
        await pickOption(page, 'شيكل');
        await chooseFund(dialog, page, data.budget.fund);
        await dialog.getByRole('button', { name: 'تأكيد الصرف', exact: true }).click();

        await expect(page.getByText('تم تأكيد الصرف.').first()).toBeVisible();

        const external = await findExternalByNumber(
            page,
            data.budget.external.number,
        );

        await external.getByRole('button', { name: 'تم الصرف' }).click();

        const confirm = page.getByRole('dialog', { name: 'تأكيد الصرف' });

        await expect(confirm.locator('#disburse-fund')).toContainText(
            data.governorates.a,
        );
        await confirm.getByRole('button', { name: 'تأكيد الصرف', exact: true }).click();

        await expect(
            page.getByText('تم تأكيد صرف الحالة.').first(),
        ).toBeVisible();
    });

    test('M4: the warning shows when the amount is above what the fund has left', async ({
        page,
    }) => {
        const card = await findByNumber(page, data.budget.study_warning.number);

        await card.getByRole('button', { name: 'تم الصرف' }).click();

        const dialog = page.getByRole('dialog', { name: 'تأكيد الصرف' });

        await chooseFund(dialog, page, data.budget.fund);
        await dialog.locator('#disburse-currency').click();
        await pickOption(page, 'شيكل');
        await dialog.locator('#disburse-amount').fill('999999');

        await expect(dialog.getByRole('alert').first()).toContainText(
            'أكبر من المتبقي',
        );
    });

    test('M6: a study is charged to another governorate and its monthly report line follows', async ({
        page,
    }) => {
        const spentOf = async (name: string) => {
            await page.goto('/budgets');

            return Number((await rowCells(page, name))[0].replace(/[^\d.]/g, ''));
        };
        const before = await spentOf(data.governorates.b);
        const card = await findByNumber(page, data.budget.study_warning.number);

        await card.getByRole('button', { name: 'تم الصرف' }).click();

        const dialog = page.getByRole('dialog', { name: 'تأكيد الصرف' });

        await dialog.locator('#disburse-amount').fill('15');
        await dialog.locator('#disburse-currency').click();
        await pickOption(page, 'شيكل');
        await chooseFund(dialog, page, data.governorates.b);
        await dialog.getByRole('button', { name: 'تأكيد الصرف', exact: true }).click();

        await expect(page.getByText('تم تأكيد الصرف.').first()).toBeVisible();
        expect(await spentOf(data.governorates.b)).toBe(before + 15);
    });
});

test.describe('monthly budget (without the permission)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('M5: the monthly screen and saving answer 403', async ({ page }) => {
        const response = await page.goto('/budgets/monthly');

        expect(response?.status()).toBe(403);
    });
});
