import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();

const amountField = (page: Page) => page.locator('#disburse-amount');
const save = (page: Page) =>
    page.getByRole('button', { name: 'حفظ التعديلات' }).click();

/** A day of the same month before the one on the field; the first of a month has none, so it stays. */
function earlierDay(shown: string): string {
    const [day, month, year] = shown.split('-');
    const earlier = String(Math.max(Number(day) - 1, 1)).padStart(2, '0');

    return `${earlier}-${month}-${year}`;
}

/** The amount of the study as its page shows it. */
const shownAmount = (page: Page, amount: string) =>
    page.getByText(amount, { exact: true }).first();

test.describe('editing a disbursed study (manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('corrects the amount and date, keeps the letter number and refuses an old form', async ({
        page,
    }) => {
        const study = data.case_studies.paid_edit;
        const letter = data.paid_edit_letter.number;

        await page.goto(`/case-studies/${study.id}`);
        await page.getByRole('link', { name: 'تعديل', exact: true }).click();

        await expect(
            page.getByText('هذه الدراسة تم صرفها.').first(),
        ).toBeVisible();
        await expect(
            page.getByText(new RegExp(`المراسلة رقم\\s*${letter}`)).first(),
        ).toBeVisible();

        await expect(amountField(page)).toHaveValue(/^120(\.00)?$/);
        await amountField(page).fill('80');
        const day = page.locator('#disbursed-on');
        const newDay = earlierDay(await day.inputValue());
        await day.fill(newDay);
        await save(page);

        await expect(
            page
                .getByText(
                    new RegExp(`تحدّثت المراسلة رقم\\s*${letter} بنفس رقمها`),
                )
                .first(),
        ).toBeVisible();
        await expect(page).toHaveURL(new RegExp(`/case-studies/${study.id}$`));
        await expect(shownAmount(page, '80.00')).toBeVisible();

        // Browser Back shows the form as it was first read: its money is stale by now.
        await page.goBack();
        await expect(page).toHaveURL(/\/edit$/);
        await amountField(page).fill('90');
        await save(page);

        await expect(
            page.getByText('تغيّر صرف هذه الدراسة').first(),
        ).toBeVisible();

        // The reload brings the amount as it is now, and a correction made from there goes through.
        await page.getByRole('link', { name: 'إعادة تحميل الصفحة' }).click();
        await expect(amountField(page)).toHaveValue(/^80(\.00)?$/);
        await amountField(page).fill('85');
        await save(page);

        await expect(page).toHaveURL(new RegExp(`/case-studies/${study.id}$`));
        await expect(shownAmount(page, '85.00')).toBeVisible();

        await page.goto('/correspondences');

        const row = page
            .getByRole('row')
            .filter({ hasText: new RegExp(`^\\s*${letter}`) });
        await expect(row).toContainText('85 دولار');
    });
});
