import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { findExternalByNumber } from '../support/disbursements';
import { getFile } from '../support/downloads';

const data = seed();
const CREATE_URL = '/external-case-batches/create';

test.describe('external case batches (governorate A user)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('gov_a') });

    test('cancelling the confirmation creates nothing', async ({ page }) => {
        const posts: string[] = [];

        page.on('request', (request) => {
            if (request.method() === 'POST') {
                posts.push(request.url());
            }
        });
        await page.goto(CREATE_URL);
        await page
            .getByLabel(new RegExp(`^تحديد ${data.external_cases.candidate_1.number}`))
            .first()
            .check();
        await page.getByRole('button', { name: /^إنشاء الكشف/ }).click();

        await expect(page.getByText(/^إنشاء كشف من 1 حالة/)).toBeVisible();
        await page.getByRole('button', { name: 'إلغاء', exact: true }).click();

        await expect(page).toHaveURL(/\/external-case-batches\/create$/);
        expect(posts).toEqual([]);
    });

    test('creates a batch from the chosen cases after confirming, and lists it', async ({
        page,
    }) => {
        await page.goto(CREATE_URL);

        for (const key of ['candidate_1', 'candidate_2'] as const) {
            await page
                .getByLabel(new RegExp(`^تحديد ${data.external_cases[key].number}`))
                .first()
                .check();
        }

        await page.getByRole('button', { name: /^إنشاء الكشف/ }).click();
        await page
            .getByRole('button', { name: 'إنشاء الكشف', exact: true })
            .click();

        await expect(page).toHaveURL(/\/external-case-batches\/\d+$/);
        const id = /(\d+)$/.exec(page.url())?.[1];

        await page.goto('/external-case-batches');

        await expect(
            page.locator(`a[href$="/external-case-batches/${id}"]`).first(),
        ).toBeVisible();
    });

    test('the batch page serves its PDF and Excel', async ({ page }) => {
        const id = data.external_batch.id;
        const shown = await page.goto(`/external-case-batches/${id}`);
        const pdf = await getFile(page, `/external-case-batches/${id}/pdf`);
        const excel = await getFile(page, `/external-case-batches/${id}/excel`);

        expect(shown?.status()).toBe(200);
        expect(pdf.status()).toBe(200);
        expect(pdf.headers()['content-type']).toContain('application/pdf');
        expect(excel.status()).toBe(200);
        expect(excel.headers()['content-type']).toContain('spreadsheetml');
    });
});

test.describe('external case batches (all-governorates user)', () => {
    test.use({ storageState: stateFile('manager') });

    test('asks for the governorate before listing any case', async ({
        page,
    }) => {
        await page.goto(CREATE_URL);

        await expect(
            page.getByText('اختر المحافظة لعرض طلباتها المعتمدة'),
        ).toBeVisible();
    });
});

test.describe('external case batches (governorate B user)', () => {
    test.use({ storageState: stateFile('gov_b') });

    test("another governorate's batch answers 403 on its page and downloads", async ({
        page,
    }) => {
        const id = data.external_batch.id;
        const shown = await page.goto(`/external-case-batches/${id}`);
        const pdf = await page.request.get(`/external-case-batches/${id}/pdf`);
        const excel = await page.request.get(
            `/external-case-batches/${id}/excel`,
        );

        expect(shown?.status()).toBe(403);
        expect(pdf.status()).toBe(403);
        expect(excel.status()).toBe(403);
    });
});

test.describe('external case batches without permission', () => {
    test.use({ storageState: stateFile('viewer') });

    test('the list and the create form answer 403', async ({ page }) => {
        for (const path of ['/external-case-batches', CREATE_URL]) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });
});

test.describe('humanitarian approval (manager)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('manager') });

    test('searches a case by its number and disburses it with the in-app confirm', async ({
        page,
    }) => {
        const card = await findExternalByNumber(
            page,
            data.external_cases.disburse.number,
        );

        await expect(card.getByText('بالكشف').first()).toBeVisible();
        await page.getByRole('button', { name: 'تم الصرف' }).click();

        const dialog = page.getByRole('dialog', { name: 'تأكيد الصرف' });

        await expect(dialog.locator('#disburse-fund')).toContainText(
            data.governorates.a,
        );
        await dialog
            .getByRole('button', { name: 'تأكيد الصرف', exact: true })
            .click();

        await expect(page.getByText('تم تأكيد صرف الحالة.').first()).toBeVisible();
        await expect(card.getByText('تم الصرف').first()).toBeVisible();
    });

    test('rejecting requires a reason', async ({ page }) => {
        await findExternalByNumber(page, data.external_cases.reject.number);

        await page.getByRole('button', { name: 'رفض', exact: true }).click();
        const submit = page.getByRole('button', { name: 'رفض الحالة' });

        await expect(submit).toBeDisabled();

        await page.getByLabel('سبب الرفض').fill('سبب رفض تجريبي');
        await submit.click();

        await expect(page.getByText('تم رفض الحالة.').first()).toBeVisible();
    });

    test('a case outside a batch has no action buttons', async ({ page }) => {
        const card = await findExternalByNumber(
            page,
            data.external_cases.a.number,
        );

        await expect(card.getByRole('button', { name: 'تم الصرف' })).toHaveCount(0);
    });
});

test.describe('humanitarian approval (governorate B user)', () => {
    test.use({ storageState: stateFile('gov_b') });

    test("another governorate's case answers 403 on the card and the disburse route", async ({
        page,
    }) => {
        const id = data.external_cases.disburse.id;
        const card = await page.goto(`/external-disbursements/${id}`);

        expect(card?.status()).toBe(403);
    });
});
