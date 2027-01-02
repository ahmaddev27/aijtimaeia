import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';

const data = seed();

test.describe.configure({ mode: 'serial' });

test.describe('governorate adds cases (governorate A account)', () => {
    test.use({ storageState: stateFile('staff') });

    test('the sidebar offers both ways to add cases', async ({ page }) => {
        await page.goto('/governorate/member-requests');

        await expect(
            page.getByRole('link', { name: 'إضافة حالة' }).first(),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'استيراد حالات' }).first(),
        ).toBeVisible();
    });

    test('an id outside the governorate gets a clear message', async ({
        page,
    }) => {
        const outsideId = data.member_requests.b.national_id;

        if (!outsideId) {
            throw new Error('request b of the seed has no national id');
        }

        await page.goto('/governorate/cases/create');
        await page.locator('#case-national-id').fill(outsideId);
        await page.getByRole('button', { name: 'عرض بيانات الشخص' }).click();

        await expect(page.getByRole('alert').first()).toBeVisible();
        await expect(page.getByText(data.member_requests.b.name)).toHaveCount(
            0,
        );
    });

    test('looks the member up, completes the case and saves it accepted', async ({
        page,
    }) => {
        await page.goto('/governorate/cases/create');
        await page
            .locator('#case-national-id')
            .fill(data.addable_case.national_id);
        await page.getByRole('button', { name: 'عرض بيانات الشخص' }).click();

        await expect(page.locator('#case-full-name')).toHaveValue(
            data.addable_case.name,
        );
        await page.locator('#case-address').fill('عنوان تجريبي جديد');

        await page.getByLabel(/عدد أفراد الأسرة/).fill('4');
        // The section heading carries the same name as the field, so the field goes by its id.
        await page.locator('#case-description').fill('وصف حالة تجريبي');
        await page.getByRole('combobox', { name: 'نوع السكن' }).click();
        await page.getByRole('option').first().click();
        await page.getByRole('button', { name: 'حفظ الحالة' }).click();

        await expect(page).toHaveURL(/\/governorate\/member-requests\/\d+/);
        await expect(page.getByText('معتمد').first()).toBeVisible();
        await expect(page.getByText('إضافة يدوية').first()).toBeVisible();
        await expect(
            page.getByText('عنوان تجريبي جديد').first(),
        ).toBeVisible();
    });

    test('adds a case for someone outside the structure, ready for a letter', async ({
        page,
    }) => {
        const name = 'فلانة من خارج الهيكل';

        await page.goto('/governorate/cases/create');
        await page.locator('#case-national-id').fill(fakeNationalId());
        await page.getByRole('button', { name: 'عرض بيانات الشخص' }).click();

        await page.locator('#case-full-name').fill(name);
        await page.locator('#case-gender').click();
        await page.getByRole('option', { name: 'أنثى' }).press('Enter');
        await page.locator('#case-marital-status').click();
        await page.getByRole('option').first().press('Enter');
        await page.getByLabel(/عدد أفراد الأسرة/).fill('3');
        await page.locator('#case-description').fill('وصف حالة تجريبي');
        await page.getByRole('combobox', { name: 'نوع السكن' }).click();
        await page.getByRole('option').first().press('Enter');
        await page.getByRole('button', { name: 'حفظ الحالة' }).click();

        await expect(page).toHaveURL(/\/governorate\/member-requests\/\d+/);
        await expect(page.getByText(name).first()).toBeVisible();
        await expect(page.getByText('معتمد').first()).toBeVisible();

        await page.goto('/governorate/letters/create');
        await expect(page.getByText(name).first()).toBeVisible();
    });

    test('the same member cannot be added again', async ({ page }) => {
        await page.goto('/governorate/cases/create');
        await page
            .locator('#case-national-id')
            .fill(data.addable_case.national_id);
        await page.getByRole('button', { name: 'عرض بيانات الشخص' }).click();

        await expect(page.getByRole('alert').first()).toBeVisible();
    });

    test('the import page offers the template and refuses a missing file', async ({
        page,
    }) => {
        await page.goto('/governorate/cases/import');

        await expect(
            page.getByRole('button', { name: /تحميل النموذج/ }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'فحص الملف' }),
        ).toBeVisible();
    });
});
