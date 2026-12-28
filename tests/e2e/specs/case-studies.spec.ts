import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { retryDownloadsOn429 } from '../support/downloads';
import { fakeNationalId } from '../support/fake-id';
import { pickOption } from '../support/select';

const data = seed();

async function lookUp(page: Page, nationalId: string) {
    await page.goto('/case-studies/create');
    await page.locator('#national-id').fill(nationalId);
    await page.getByRole('button', { name: 'بحث', exact: true }).click();
}

test.describe('case studies (researcher)', () => {
    test.use({ storageState: stateFile('researcher') });

    test('creates a study for an existing person, downloads the letter and lists it as pending', async ({
        page,
    }) => {
        const person = data.persons.create;

        await lookUp(page, person.national_id);
        await page.locator('#sender').click();
        await page.getByRole('option', { name: data.committees.a }).click();
        await page.locator('#family-size').fill('4');
        await page.locator('#housing-type').scrollIntoViewIfNeeded();
        await page.locator('#housing-type').click();
        await pickOption(page, 'ملك');
        await page.locator('#case-description').fill('وصف حالة تجريبي للمتصفح');
        await page
            .getByRole('button', { name: 'إنشاء دراسة حالة', exact: true })
            .click();

        await expect(page).toHaveURL(/\/case-studies\/\d+$/);
        await expect(page.getByText('قيد الانتظار').first()).toBeVisible();

        await retryDownloadsOn429(page, /\/case-studies\/\d+\/letter/);

        const [response, download] = await Promise.all([
            page.waitForResponse((r) =>
                /\/case-studies\/\d+\/letter$/.test(r.url()),
            ),
            page.waitForEvent('download'),
            page.getByRole('button', { name: 'تحميل الكتاب PDF' }).click(),
        ]);

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('application/pdf');
        expect(download.suggestedFilename()).toMatch(/\.pdf$/);
        expect(
            fs
                .readFileSync(await download.path())
                .subarray(0, 4)
                .toString('latin1'),
        ).toBe('%PDF');

        await page.goto('/case-studies');
        await expect(page.getByText(person.name).first()).toBeVisible();
        await expect(page.getByText('قيد الانتظار').first()).toBeVisible();
    });

    test('a study sent by another party needs a typed name, then edits and filters by the sender', async ({
        page,
    }) => {
        await lookUp(page, data.persons.edit.national_id);
        await page.locator('#sender').click();
        await page.getByRole('option', { name: 'أخرى' }).click();
        await page.locator('#family-size').fill('3');
        await page.locator('#housing-type').scrollIntoViewIfNeeded();
        await page.locator('#housing-type').click();
        await pickOption(page, 'ملك');
        await page.locator('#case-description').fill('وصف حالة تجريبي للمتصفح');
        await page
            .getByRole('button', { name: 'إنشاء دراسة حالة', exact: true })
            .click();
        await expect(page.locator('#sender-name')).toBeVisible();
        await expect(page.getByText('اكتب اسم الجهة المرسلة')).toBeVisible();

        await page.locator('#sender-name').fill('جهة تجريبية أخرى');
        await page
            .getByRole('button', { name: 'إنشاء دراسة حالة', exact: true })
            .click();

        await expect(page).toHaveURL(/\/case-studies\/\d+$/);
        await expect(page.getByText('جهة تجريبية أخرى').first()).toBeVisible();

        await page.goto('/case-studies?sender=other');
        await expect(
            page.getByText(data.persons.edit.name).first(),
        ).toBeVisible();
    });

    test('warns when the person already has a pending study', async ({
        page,
    }) => {
        await lookUp(page, data.persons.duplicate.national_id);

        await expect(
            page.getByText('لهذا الشخص دراسة قيد الانتظار'),
        ).toBeVisible();
    });

    test('the list finds a study by name in any word order or by national id, and says why unsearchable text finds nothing', async ({
        page,
    }) => {
        const target = data.persons.disburse;
        const other = data.persons.reject;
        await page.goto('/case-studies');
        const box = page.getByLabel('بحث بالاسم أو رقم الهوية');

        await box.fill('الفرضي خالد');
        await expect(page.getByText(target.name).first()).toBeVisible();
        await expect(page.getByText(other.name)).toHaveCount(0);

        await box.fill(target.national_id);
        await expect(page.getByText(target.name).first()).toBeVisible();
        await expect(page.getByText(other.name)).toHaveCount(0);

        await box.fill('ع');
        await expect(
            page.getByText(
                'أدخل اسماً من حرفين على الأقل أو 3 أرقام على الأقل من رقم الهوية (حتى 12 رقماً).',
            ),
        ).toBeVisible();

        await page.getByLabel('مسح البحث').click();
        await expect(box).toHaveValue('');
        await expect(page.getByText(other.name).first()).toBeVisible();
    });

    test('a typed name lists the close one in the registry, which can be taken and left again', async ({
        page,
    }) => {
        const person = data.persons.create;
        const typed = 'سلما نور المثالية';
        await page.setViewportSize({ width: 360, height: 800 });
        await page.goto('/case-studies/create');
        await page
            .getByRole('button', { name: 'شخص بلا هوية: إدخال يدوي' })
            .click();
        await page.locator('#person-full-name').fill(typed);

        const panel = page.getByRole('region', {
            name: 'أسماء قريبة في الهيكل',
        });
        await expect(panel.getByText(person.name)).toBeVisible();
        expect(
            await page.evaluate(
                () =>
                    document.documentElement.scrollWidth <=
                    document.documentElement.clientWidth,
            ),
        ).toBe(true);

        await panel
            .getByRole('button', { name: `اختيار ${person.name}` })
            .click();
        await expect(page.locator('#national-id')).toHaveValue(
            person.national_id,
        );

        await page.getByRole('button', { name: 'ليس هو، اسم جديد' }).click();
        await expect(page.locator('#person-full-name')).toHaveValue(typed);
    });

    test('an unknown national id offers manual entry instead of a study', async ({
        page,
    }) => {
        await lookUp(page, fakeNationalId());

        await expect(page.getByText('لا يوجد شخص بهذه الهوية')).toBeVisible();
    });

    test('a hover on a sidebar link does not ask; a click asks, and leaving opens the page', async ({
        page,
    }) => {
        await lookUp(page, data.persons.create.national_id);
        await page.locator('#family-size').fill('7');

        const home = page
            .locator('[data-sidebar="sidebar"]')
            .getByRole('link', { name: 'الرئيسية', exact: true })
            .first();
        const prefetched = page.waitForRequest(
            (request) => request.headers()['purpose'] === 'prefetch',
        );
        await home.hover();
        await prefetched;
        await expect(page.getByRole('alertdialog')).toHaveCount(0);

        await home.click();
        await expect(page.getByRole('alertdialog')).toBeVisible();
        await page.getByRole('button', { name: 'مغادرة دون حفظ' }).click();

        await expect(page).toHaveURL(/\/dashboard$/);
    });
});

test.describe('case studies without permission', () => {
    test.use({ storageState: stateFile('viewer') });

    test('the create page and the list answer 403', async ({ page }) => {
        for (const path of ['/case-studies/create', '/case-studies']) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });
});
