import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { pickOption } from '../support/select';

const data = seed();
const HOME = '/governorate';

test.describe('governorate home (governorate A account)', () => {
    test.use({ storageState: stateFile('staff') });

    test('opens first in the menu and shows the four number groups', async ({
        page,
    }) => {
        await page.goto(HOME);

        await expect(
            page.getByRole('heading', { level: 1, name: 'الرئيسية' }),
        ).toBeVisible();
        await expect(
            page.locator('[data-sidebar="content"] a').first(),
        ).toHaveText('الرئيسية');

        for (const title of [
            'الطلبات',
            'الكتب المرسلة للجنة',
            'عند اللجنة',
            'الموازنة',
        ]) {
            await expect(
                page.getByRole('heading', { level: 2, name: title, exact: true }),
            ).toBeVisible();
        }
    });

    test('shows what its letters made at the committee, per currency', async ({
        page,
    }) => {
        await page.goto(HOME);

        const committee = page.getByRole('region', { name: 'عند اللجنة', exact: true });
        const stat = (title: string) =>
            committee.locator('a, div').filter({ hasText: title }).last();

        await expect(stat('تم الصرف')).toHaveText(
            new RegExp(`تم الصرف\\s*${data.governorate_home.disbursed}$`),
        );
        await expect(stat('مرفوضة')).toHaveText(
            new RegExp(`مرفوضة\\s*${data.governorate_home.rejected}$`),
        );
        await expect(stat('المصروف بالشيكل')).toContainText(
            data.governorate_home.ils,
        );
        await expect(stat('المصروف بالدولار')).toContainText(
            data.governorate_home.usd,
        );
    });

    test('shows the budget of each currency apart', async ({ page }) => {
        await page.goto(HOME);

        const budget = page.getByRole('region', { name: 'الموازنة', exact: true });

        await expect(
            budget.getByRole('heading', { level: 3, name: 'شيكل' }),
        ).toBeVisible();
        await expect(
            budget.getByRole('heading', { level: 3, name: 'دولار' }),
        ).toBeVisible();
        await expect(budget.getByText('المتبقي')).toHaveCount(2);
    });

    test('a request number opens the list for the month and its status', async ({
        page,
    }) => {
        await page.goto(HOME);
        await page
            .getByRole('region', { name: 'الطلبات', exact: true })
            .getByRole('link', { name: /بانتظار المراجعة/ })
            .click();

        await expect(page).toHaveURL(/\/governorate\/member-requests\?/);
        await expect(page).toHaveURL(/status=pending/);
        await expect(page).toHaveURL(/source=link/);
        await expect(page).toHaveURL(/date_from=\d{4}-\d{2}-01/);
        await expect(
            page.getByText(data.member_requests.a1.name).first(),
        ).toBeVisible();
    });

    test('another year shows no numbers and keeps the month picker', async ({
        page,
    }) => {
        await page.goto(HOME);

        const year = new Date().getFullYear() - 1;

        await page.locator('#home-year').click();
        await pickOption(page, String(year));

        await expect(page).toHaveURL(new RegExp(`year=${year}`));
        await expect(page.locator('#home-year')).toContainText(String(year));

        const requests = page.getByRole('region', { name: 'الطلبات', exact: true });

        await expect(
            requests.getByRole('link', { name: /طلبات الرابط/ }),
        ).toContainText('0');
    });
});

test.describe('governorate home on a phone', () => {
    test.use({
        storageState: stateFile('staff'),
        viewport: { width: 360, height: 740 },
    });

    test('fits the screen without sideways scrolling', async ({ page }) => {
        await page.goto(HOME);
        await expect(
            page.getByRole('heading', { level: 2, name: 'الموازنة', exact: true }),
        ).toBeVisible();

        const overflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );

        expect(overflow).toBeLessThanOrEqual(0);
        await expect(page.locator('#home-month')).toBeVisible();
    });
});

test.describe('governorate home (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('answers 403', async ({ page }) => {
        const response = await page.goto(HOME);

        expect(response?.status()).toBe(403);
    });
});
