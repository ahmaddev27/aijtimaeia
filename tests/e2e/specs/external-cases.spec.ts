import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { getFile } from '../support/downloads';
import { fakeNationalId } from '../support/fake-id';

const data = seed();
const CREATE_URL = '/external-cases/create';

async function lookUp(page: Page, nationalId: string) {
    await page.goto(CREATE_URL);
    await page.locator('#national-id').fill(nationalId);
    await page.getByRole('button', { name: 'بحث', exact: true }).click();
}

/** A fake mobile number built at run time: no phone literal is ever written in the code. */
function fakePhone(): string {
    return `05${Array.from({ length: 8 }, () => Math.floor(Math.random() * 10)).join('')}`;
}

async function fillNewCase(page: Page) {
    await page.locator('#person-full-name').fill('شخص تجريبي من خارج الهيكل');
    await page.locator('#person-gender').click();
    await page.getByRole('option', { name: 'ذكر' }).click();
    await page.locator('#person-marital-status').click();
    await page.getByRole('option').first().click();
    await page.locator('#person-phone').fill(fakePhone());
    await page.locator('#family-size').fill('3');
    await page.locator('#housing-type').click();
    await page.getByRole('option', { name: 'ملك' }).click();
    await page.locator('#case-description').fill('وصف حالة تجريبي للمتصفح');
    await page.locator('#case-amount').fill('150');
    await page.locator('#case-currency').click();
    // Enter, not click: this option sits at the bottom of the page and the popper keeps moving, so a click never gets "stable".
    await page.getByRole('option', { name: 'دولار' }).press('Enter');
}

test.describe('external cases (governorate A user)', () => {
    test.use({ storageState: stateFile('gov_a') });

    test('creates a case and prints the letter', async ({ page }) => {
        await lookUp(page, fakeNationalId());
        await fillNewCase(page);
        await page.getByRole('button', { name: 'حفظ الحالة' }).click();

        await expect(page).toHaveURL(/\/external-cases\/\d+$/);

        const href = await page
            .getByRole('link', { name: 'طباعة الكتاب' })
            .getAttribute('href');
        const response = await getFile(page, href ?? '');

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('application/pdf');
        expect(
            (await response.body()).subarray(0, 5).toString('latin1'),
        ).toBe('%PDF-');
    });

    test('a new case is approved at once, with no governorate decision', async ({
        page,
    }) => {
        await lookUp(page, fakeNationalId());
        await fillNewCase(page);
        await page.getByRole('button', { name: 'حفظ الحالة' }).click();

        await expect(page).toHaveURL(/\/external-cases\/\d+$/);
        await expect(page.getByText('معتمدة').first()).toBeVisible();
        await expect(page.getByText('قرار المحافظة')).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'تعديل' })).toBeVisible();
    });

    test('an id of a structure member is stopped', async ({ page }) => {
        await lookUp(page, data.persons.hamza.national_id);

        await expect(page.getByText('من أعضاء الهيكل').first()).toBeVisible();
        await expect(page.locator('#person-full-name')).toHaveCount(0);
    });

    test('opens its own governorate case', async ({ page }) => {
        const response = await page.goto(
            `/external-cases/${data.external_cases.a.id}`,
        );

        expect(response?.status()).toBe(200);
    });
});

test.describe('external cases (governorate B user)', () => {
    test.use({ storageState: stateFile('gov_b') });

    test("another governorate's case and letter answer 403 by direct URL", async ({
        page,
    }) => {
        const id = data.external_cases.a.id;
        const show = await page.goto(`/external-cases/${id}`);
        const letter = await page.request.get(`/external-cases/${id}/letter`);

        expect(show?.status()).toBe(403);
        expect(letter.status()).toBe(403);
    });

    test('the edit page of another governorate case is refused', async ({
        page,
    }) => {
        const response = await page.goto(
            `/external-cases/${data.external_cases.a.id}/edit`,
        );

        expect(response?.status()).toBe(403);
    });
});

test.describe('external cases without permission', () => {
    test.use({ storageState: stateFile('viewer') });

    test('the list and the entry form answer 403', async ({ page }) => {
        for (const path of ['/external-cases', CREATE_URL]) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });
});
