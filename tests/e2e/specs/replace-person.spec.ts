import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { pickOption } from '../support/select';

const data = seed();

test.describe('study dates and replacing the person (manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('gives a study to another person and keeps its number', async ({
        page,
    }) => {
        const study = data.case_studies.replace;
        const before = data.persons.replace_old;
        const after = data.persons.replace_new;

        await page.goto(`/case-studies/${study.id}`);
        await page
            .getByRole('button', { name: 'استبدال الاسم', exact: true })
            .click();

        const dialog = page.getByRole('dialog');
        await expect(dialog).toContainText(before.name);
        await dialog.getByLabel('اكتب الاسم الجديد').fill(after.name);
        await dialog
            .getByRole('button', { name: `اختيار ${after.name}` })
            .click();
        await expect(dialog).toContainText(after.national_id);
        await dialog.getByRole('button', { name: 'تأكيد الاستبدال' }).click();

        await expect(page).toHaveURL(
            new RegExp(`/case-studies/${study.id}/edit$`),
        );
        await expect(page.getByText('تم استبدال الاسم.').first()).toBeVisible();

        await page.goto(`/case-studies/${study.id}`);
        await expect(page.getByText(after.name).first()).toBeVisible();
        await expect(page.getByText(before.name)).toHaveCount(0);
        await expect(
            page.getByText(String(study.number)).first(),
        ).toBeVisible();
    });

    test('creates a study with an earlier date', async ({ page }) => {
        await page.goto('/case-studies/create');
        await page
            .locator('#national-id')
            .fill(data.persons.replace_old.national_id);
        await page.getByRole('button', { name: 'بحث', exact: true }).click();
        await page.locator('#sender').click();
        await page.getByRole('option', { name: data.committees.a }).click();
        await page.locator('#study-date').fill('15-02-2026');
        await page.locator('#family-size').fill('4');
        await page.locator('#housing-type').scrollIntoViewIfNeeded();
        await page.locator('#housing-type').click();
        await pickOption(page, 'ملك');
        await page.locator('#case-description').fill('وصف حالة بتاريخ سابق');
        await page
            .getByRole('button', { name: 'إنشاء دراسة حالة', exact: true })
            .click();

        await expect(page).toHaveURL(/\/case-studies\/\d+$/);
        await expect(page.getByText('15-02-2026').first()).toBeVisible();
    });
});
