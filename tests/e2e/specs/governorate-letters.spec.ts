import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { getFile } from '../support/downloads';

const data = seed();
const NOTE = 'ملاحظة تجريبية للجنة';
const REASON = 'سبب رفض تجريبي';
const PUBLIC = process.env.INTAKE_URL ?? 'http://localhost:8000';
const FAILED = 'تعذّر التحقق من البيانات';

/** Filled by the governorate tests and read by the committee tests: one letter travels through the whole spec. */
const letter = { id: 0, number: '' };

const requestUrl = (key: keyof typeof data.member_requests) =>
    `/governorate/member-requests/${data.member_requests[key].id}`;

async function expectPdf(page: Page, url: string) {
    const response = await getFile(page, url);

    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('application/pdf');

    // Kept for CI to upload, to review the look.
    fs.writeFileSync(
        test.info().outputPath('letter-governorate.pdf'),
        await response.body(),
    );
}

/** «تحميل Word» of the open page: a .docx is a zip, so its first bytes are PK. */
async function expectWord(page: Page) {
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: 'تحميل Word' }).click(),
    ]);
    const path = test.info().outputPath('letter-governorate.docx');

    expect(download.suggestedFilename()).toMatch(/^\d+-\d+\.docx$/);
    await download.saveAs(path);
    expect(fs.readFileSync(path).subarray(0, 2).toString('latin1')).toBe('PK');
}

/** Gives every chosen request the same proposal, the way the «تطبيق على الكل» helper does. */
async function applyToAll(page: Page, amount: string, currency: string) {
    await page.locator('#proposal-shared-amount').fill(amount);
    await page.locator('#proposal-shared-currency').scrollIntoViewIfNeeded();
    await page.locator('#proposal-shared-currency').click();
    await page.getByRole('option', { name: currency }).focus();
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: 'تطبيق على الكل' }).click();
}

test.describe.configure({ mode: 'serial' });

test.describe('governorate letters (governorate A account)', () => {
    test.use({ storageState: stateFile('staff') });

    test('approves a pending request after confirming', async ({ page }) => {
        await page.goto(requestUrl('a3'));
        await page.getByRole('button', { name: 'قبول', exact: true }).click();

        const dialog = page.getByRole('alertdialog');

        await expect(dialog).toBeVisible();
        await dialog.getByRole('button', { name: 'قبول', exact: true }).click();

        await expect(page.getByText('معتمد').first()).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'قبول', exact: true }),
        ).toHaveCount(0);
    });

    test('rejecting needs a reason', async ({ page }) => {
        await page.goto(requestUrl('a2'));
        await page.getByRole('button', { name: 'رفض', exact: true }).click();

        const dialog = page.getByRole('dialog');

        await dialog.getByRole('button', { name: 'رفض الطلب' }).click();
        await expect(dialog.getByRole('alert').first()).toBeVisible();

        await dialog.getByLabel(/سبب الرفض/).fill(REASON);
        await dialog.getByRole('button', { name: 'رفض الطلب' }).click();

        await expect(dialog).toHaveCount(0);
        await expect(page.getByText('مرفوض').first()).toBeVisible();
        await expect(page.getByText(REASON).first()).toBeVisible();
    });

    test('a rejected member cannot ask again through the link with a new ticket', async ({
        page,
    }) => {
        const nationalId = data.member_requests.a2.national_id ?? '';

        await page.goto(`${PUBLIC}/`);
        await page.locator('#national-id').fill(nationalId);
        await page.locator('#ticket-code').fill(data.fresh_ticket_code);
        await page.getByRole('button', { name: 'متابعة' }).click();

        await expect(page.getByRole('alert')).toHaveText(FAILED);
        await expect(page).not.toHaveURL(/\/request$/);
    });

    test('sends a letter with a note and finds it under the sent letters', async ({
        page,
    }) => {
        await page.goto('/governorate/letters/create');

        for (const key of ['approved_1', 'approved_2'] as const) {
            await page
                .getByLabel(`تحديد ${data.member_requests[key].name}`)
                .first()
                .check();
        }

        await page.getByLabel(/ملاحظة للجنة/).fill(NOTE);
        await page.getByRole('button', { name: /^إرسال للجنة \(2\)/ }).click();
        await expect(page.getByText('المبلغ المقترح مطلوب.').first()).toBeVisible();

        await applyToAll(page, '100', 'شيكل');
        await page
            .getByLabel(`المبلغ المقترح لـ ${data.member_requests.approved_2.name}`)
            .fill('250.50');
        await expect(page.getByRole('status')).toContainText('350.50');
        await page.getByRole('button', { name: /^إرسال للجنة \(2\)/ }).click();

        const dialog = page.getByRole('alertdialog');

        await expect(dialog).toContainText(
            'سيُرسل الكتاب ولا يمكن تعديله بعد الإرسال',
        );
        await dialog
            .getByRole('button', { name: 'إرسال للجنة', exact: true })
            .click();

        await expect(page).not.toHaveURL(/\/create$/);
        await page.goto('/governorate/letters');

        const link = page.locator('table a[href*="/governorate/letters/"]').first();

        await expect(link).toBeVisible();
        letter.id = Number(
            (await link.getAttribute('href'))?.match(/(\d+)$/)?.[1],
        );
        letter.number = ((await link.textContent()) ?? '').trim();
        expect(letter.id).toBeGreaterThan(0);
    });

    test('shows the letter with its names and prints the PDF', async ({
        page,
    }) => {
        await page.goto(`/governorate/letters/${letter.id}`);

        await expect(
            page.getByText(data.member_requests.approved_1.name).first(),
        ).toBeVisible();
        await expect(page.getByText(NOTE).first()).toBeVisible();
        await expect(page.getByText('مجموع المبلغ المقترح').first()).toBeVisible();
        await expect(page.getByText('بانتظار اللجنة').first()).toBeVisible();
        await expectPdf(page, `/governorate/letters/${letter.id}/pdf`);
        await expectWord(page);
    });

    test('a sent request cannot be chosen again', async ({ page }) => {
        await page.goto('/governorate/letters/create');

        await expect(
            page.getByLabel(`تحديد ${data.member_requests.a3.name}`).first(),
        ).toBeVisible();
        await expect(
            page.getByLabel(`تحديد ${data.member_requests.approved_1.name}`),
        ).toHaveCount(0);
    });

    test('finds a request by name', async ({ page }) => {
        const last = data.member_requests.paged_last.name;

        await page.goto('/governorate/letters/create');
        await page.getByLabel('بحث بالاسم').fill('الأخير');

        await expect(page.getByLabel(`تحديد ${last}`).first()).toBeVisible();
        await expect(
            page.getByLabel(`تحديد ${data.member_requests.a3.name}`),
        ).toHaveCount(0);
    });

    test('picks a request from page two, keeps it, and sends', async ({
        page,
    }) => {
        const last = data.member_requests.paged_last.name;

        await page.goto('/governorate/letters/create');
        await expect(page.getByLabel(`تحديد ${last}`)).toHaveCount(0);

        await page.getByRole('button', { name: 'التالي', exact: true }).click();
        await page.getByLabel(`تحديد ${last}`).first().check();

        await page.getByRole('button', { name: 'السابق', exact: true }).click();
        await page
            .getByLabel(`تحديد ${data.member_requests.a3.name}`)
            .first()
            .check();

        await expect(
            page.getByRole('region', { name: 'الطلبات المختارة' }),
        ).toContainText(last);
        await applyToAll(page, '75', 'دولار');
        await page.getByRole('button', { name: /^إرسال للجنة \(2\)/ }).click();
        await page
            .getByRole('alertdialog')
            .getByRole('button', { name: 'إرسال للجنة', exact: true })
            .click();

        await expect(page).not.toHaveURL(/\/create$/);
        await expect(page.getByText(last).first()).toBeVisible();
    });

    test("another governorate's letter answers 404", async ({ page }) => {
        const response = await page.goto(
            `/governorate/letters/${data.other_letter.id}`,
        );

        expect(response?.status()).toBe(404);
    });
});

test.describe('incoming letters (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('the menu shows the incoming letters with a counter', async ({
        page,
    }) => {
        await page.goto('/dashboard');

        await expect(
            page.getByRole('link', { name: /الكتب الواردة من المحافظات/ }).first(),
        ).toBeVisible();
        await expect(
            page.locator('[data-sidebar="menu-badge"]').first(),
        ).toBeVisible();
    });

    test('lists the new letter, opens it and follows a name to its request', async ({
        page,
    }) => {
        await page.goto('/incoming-letters');

        const row = page.getByRole('row').filter({ hasText: letter.number });

        await expect(row).toContainText('جديد');
        await row.getByRole('link', { name: letter.number }).click();

        await expect(page).toHaveURL(`/incoming-letters/${letter.id}`);
        await expect(page.getByText(NOTE).first()).toBeVisible();

        await page
            .getByRole('link', { name: data.member_requests.approved_1.name })
            .first()
            .click();

        await expect(page).toHaveURL(
            new RegExp(`/incoming-letters/${letter.id}/requests/\\d+$`),
        );
        await expect(
            page.getByText(data.member_requests.approved_1.name).first(),
        ).toBeVisible();
    });

    test('filters the list by status', async ({ page }) => {
        await page.goto('/incoming-letters');

        const filter = page.getByLabel('الحالة').first();

        await filter.scrollIntoViewIfNeeded();
        await filter.click();
        await page.getByRole('option', { name: 'منتهي' }).click();

        await expect(page.getByText(letter.number).first()).toBeVisible();

        await filter.scrollIntoViewIfNeeded();
        await filter.click();
        await page.getByRole('option', { name: 'جديد' }).click();

        await expect(page.getByText(data.other_letter.number).first()).toBeVisible();
        await expect(page.getByText(letter.number)).toHaveCount(0);
    });

    test('shows every name of the sent letter as processed, since its study was made at once', async ({
        page,
    }) => {
        await page.goto(`/incoming-letters/${letter.id}`);

        await expect(page.getByText('بانتظار المعالجة')).toHaveCount(0);
        await expect(page.getByText('تمت المعالجة').first()).toBeVisible();
    });

    test('the names of the letter wait in the pending studies list', async ({
        page,
    }) => {
        await page.goto('/disbursements/pending');

        await expect(
            page.getByText(data.member_requests.approved_1.name).first(),
        ).toBeVisible();
    });

    test('prints the letter PDF', async ({ page }) => {
        await page.goto(`/incoming-letters/${letter.id}`);

        await expect(
            page.getByRole('button', { name: 'طباعة PDF' }),
        ).toBeVisible();
        await expectPdf(page, `/incoming-letters/${letter.id}/pdf`);
    });
});

test.describe('the committee decides on the proposed amounts (disbursement approver)', () => {
    test.use({ storageState: stateFile('approver') });

    test('approves one request as the governorate proposed it', async ({ page }) => {
        await page.goto('/disbursements');
        await page
            .getByPlaceholder('رقم الصادر أو الهوية أو الاسم')
            .fill(data.member_requests.approved_1.name);
        await page.getByRole('button', { name: 'بحث', exact: true }).click();
        await page.getByRole('button', { name: 'تم الصرف' }).click();

        await expect(page.locator('#disburse-amount')).toHaveValue('100');
        await expect(page.getByRole('note')).toContainText(
            'المبلغ المقترح من المحافظة',
        );
        await page
            .getByRole('button', { name: 'تأكيد الصرف', exact: true })
            .click();

        await expect(page.getByText('تم تأكيد الصرف.').first()).toBeVisible();
    });

    test('approves another with a different amount, the proposal stays in view', async ({
        page,
    }) => {
        await page.goto('/disbursements');
        await page
            .getByPlaceholder('رقم الصادر أو الهوية أو الاسم')
            .fill(data.member_requests.approved_2.name);
        await page.getByRole('button', { name: 'بحث', exact: true }).click();
        await page.getByRole('button', { name: 'تم الصرف' }).click();
        await page.locator('#disburse-amount').fill('200');

        await expect(page.getByRole('note')).toContainText('250.5');
        await page
            .getByRole('button', { name: 'تأكيد الصرف', exact: true })
            .click();

        await expect(page.getByText('تم تأكيد الصرف.').first()).toBeVisible();
    });
});

test.describe('the governorate sees the committee decision (governorate A account)', () => {
    test.use({ storageState: stateFile('staff') });

    test('shows approved as it is, and changed with the new amount', async ({ page }) => {
        await page.goto(`/governorate/letters/${letter.id}`);

        await expect(page.getByText('اعتُمد كما هو').first()).toBeVisible();
        await expect(page.getByText('عُدّل إلى 200 شيكل').first()).toBeVisible();
    });
});
