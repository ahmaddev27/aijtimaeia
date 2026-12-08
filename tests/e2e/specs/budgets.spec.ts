import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();
const NEW_FUND = 'صندوق تجريبي للمتصفح';

/** Today as the date field takes it (dd-mm-yyyy). */
function today(): string {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${pad(now.getDate())}-${pad(now.getMonth() + 1)}-${now.getFullYear()}`;
}

test.describe('monthly budget report (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('B1: the report shows the eight columns and the total row', async ({
        page,
    }) => {
        await page.goto('/budgets');

        const table = page.getByRole('table', { name: 'جدول الموازنة الشهرية' });

        for (const title of [
            'الرقم',
            'المحافظة',
            'المبلغ المصروف',
            'المبلغ الشهري',
            'مبلغ مرحّل',
            'المبلغ المتوفر',
            'رصيد إضافي',
            'المبلغ المتبقي',
        ]) {
            await expect(
                table.getByRole('columnheader', { name: title }),
            ).toBeVisible();
        }

        await expect(table.getByText(data.governorates.a).first()).toBeVisible();
        await expect(table.getByText(data.budget.fund).first()).toBeVisible();
        await expect(table.getByText('المجموع الكلي').first()).toBeVisible();
    });

    test('B2: the month and currency selects reload the report', async ({
        page,
    }) => {
        await page.goto('/budgets');
        await page.locator('#report-currency').click();
        await page.getByRole('option', { name: 'دولار', exact: true }).click();

        await expect(page).toHaveURL(/currency=USD/);

        await page.locator('#report-month').click();
        await page.getByRole('option', { name: 'يناير', exact: true }).click();

        await expect(page).toHaveURL(/month=1/);
        await expect(
            page.getByRole('heading', { level: 2 }).first(),
        ).toContainText('يناير');
    });

    test('B3: adds an extra balance on the line page and finds it', async ({
        page,
    }) => {
        await page.goto('/budgets');
        await page
            .getByRole('link', { name: data.governorates.a })
            .first()
            .click();

        const form = page.getByRole('form', { name: 'إضافة رصيد إضافي' });
        await form.locator('#budget-amount').fill('40.50');
        await form.locator('#budget-date').fill(today());
        await form
            .locator('#budget-note')
            .fill('رصيد إضافي تجريبي لاختبار المتصفح');
        await form.getByRole('button', { name: 'حفظ الرصيد' }).click();

        await expect(
            page.getByText('رصيد إضافي تجريبي لاختبار المتصفح').first(),
        ).toBeVisible();
    });

    test('B4: adds a fund and switches it off', async ({ page }) => {
        await page.goto('/budgets');
        await page.getByRole('link', { name: 'الصناديق' }).click();
        await page.getByLabel('اسم الصندوق').fill(NEW_FUND);
        await page.getByRole('button', { name: 'إضافة صندوق' }).click();

        await expect(page.getByText(NEW_FUND).first()).toBeVisible();

        await page.getByRole('button', { name: `تعطيل ${NEW_FUND}` }).click();

        await expect(
            page.getByRole('button', { name: `تفعيل ${NEW_FUND}` }),
        ).toBeVisible();
    });

    test('B5: the report offers both export buttons', async ({ page }) => {
        await page.goto('/budgets');

        await expect(
            page.getByRole('button', { name: 'تصدير Excel' }).first(),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'تصدير PDF' }).first(),
        ).toBeVisible();
    });
});

test.describe('monthly budget report (without the permission)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('B6: the report and the funds screen answer 403', async ({ page }) => {
        for (const path of ['/budgets', '/budgets/funds']) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });
});
