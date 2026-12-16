import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { STATE_DIR, stateFile } from '../support/accounts';
import { fakeNationalId } from '../support/fake-id';

type IntakeState = {
    member: { national_id: string; full_name: string };
    second: { national_id: string };
    bound: { national_id: string };
    wrong: { national_id: string };
    outsider: { national_id: string };
    codes: { flow: string; wrong_ids: string; bound: string };
};

/** What E2eSeeder wrote for the public link; read at run time so no id or number is written in the code. */
function intake(): IntakeState {
    const file = path.join(STATE_DIR, 'data.json');

    return (JSON.parse(fs.readFileSync(file, 'utf8')) as { intake: IntakeState }).intake;
}

// The public link answers on its own host name: the app is served on 127.0.0.1 and INTAKE_DOMAIN is "localhost"
// (.github/workflows/e2e.yml), so the same server shows both sides.
const PUBLIC = process.env.INTAKE_URL ?? 'http://localhost:8000';
const FAILED = 'تعذّر التحقق من البيانات';

async function check(page: Page, nationalId: string, code: string) {
    await page.goto(`${PUBLIC}/`);
    await page.locator('#national-id').fill(nationalId);
    await page.locator('#ticket-code').fill(code);
    await page.getByRole('button', { name: 'متابعة' }).click();
}

test.describe('the public request link (a visitor, no sign-in)', () => {
    test('a wrong id and a wrong number get the same message', async ({
        page,
    }) => {
        const state = intake();

        await check(page, fakeNationalId(), state.codes.flow);
        await expect(page.getByRole('alert')).toHaveText(FAILED);

        await check(page, state.wrong.national_id, '00000000');
        await expect(page.getByRole('alert')).toHaveText(FAILED);
    });

    test('the page header is the heading, and no internal link or menu shows', async ({
        page,
    }) => {
        await page.goto(`${PUBLIC}/`);

        await expect(
            page.getByRole('heading', { name: 'لجنة الشؤون الاجتماعية' }),
        ).toBeVisible();
        await expect(page.getByRole('navigation')).toHaveCount(0);
        await expect(page.getByRole('link')).toHaveCount(0);
    });

    test('the internal login does not exist on this host', async ({
        request,
    }) => {
        expect((await request.get(`${PUBLIC}/login`)).status()).toBe(404);
        expect((await request.get(`${PUBLIC}/dashboard`)).status()).toBe(404);
    });

    test('three wrong ids revoke the ticket, so even the right id fails', async ({
        page,
    }) => {
        const state = intake();

        for (let attempt = 0; attempt < 3; attempt++) {
            await check(page, fakeNationalId(), state.codes.wrong_ids);
            await expect(page.getByRole('alert')).toHaveText(FAILED);
        }

        await check(page, state.wrong.national_id, state.codes.wrong_ids);
        await expect(page.getByRole('alert')).toHaveText(FAILED);
    });

    test('an id of another governorate is refused with the same message', async ({
        page,
    }) => {
        const state = intake();

        await check(page, state.outsider.national_id, state.codes.flow);
        await expect(page.getByRole('alert')).toHaveText(FAILED);
    });

    test('an id that is not 9 digits is refused in the browser, with the hint shown', async ({
        page,
    }) => {
        const state = intake();

        await page.goto(`${PUBLIC}/`);
        await expect(page.getByText('رقم من 9 خانات')).toBeVisible();
        await page.locator('#national-id').fill('12345');
        await page.locator('#ticket-code').fill(state.codes.flow);
        await page.getByRole('button', { name: 'متابعة' }).click();

        await expect(
            page.getByText('رقم الهوية يجب أن يكون 9 أرقام'),
        ).toBeVisible();
        await expect(page).not.toHaveURL(/\/request$/);
    });

    test('a ticket is bound to its first id: the bound id opens the form again, another id of the same governorate fails', async ({
        page,
    }) => {
        const state = intake();

        await check(page, state.bound.national_id, state.codes.bound);
        await expect(page).toHaveURL(/\/request$/);

        await check(page, state.second.national_id, state.codes.bound);
        await expect(page.getByRole('alert')).toHaveText(FAILED);

        await check(page, state.bound.national_id, state.codes.bound);
        await expect(page).toHaveURL(/\/request$/);
    });

    test('the right id and number open the form prefilled, the member edits it, saving ends on the thank-you page and spends the ticket', async ({
        page,
    }) => {
        const state = intake();

        await check(page, state.member.national_id, state.codes.flow);
        await expect(page).toHaveURL(/\/request$/);
        await expect(page.locator('#member-full-name')).toHaveValue(
            state.member.full_name,
        );
        await expect(page.locator('#member-gender')).toContainText('ذكر');
        await expect(page.locator('#family-size')).toHaveValue('');

        await page.locator('#member-full-name').fill('اسم يكتبه العضو بنفسه');

        // An incomplete form stays open with its errors and everything typed, and nothing is spent (#354).
        await page.getByRole('button', { name: 'إرسال الطلب' }).click();
        await expect(page.getByText(/لم يُرسل الطلب/)).toBeVisible();
        await expect(page).toHaveURL(/\/request$/);
        await expect(page.locator('#family-size')).toHaveAttribute(
            'aria-invalid',
            'true',
        );
        await expect(page.locator('#member-full-name')).toHaveValue(
            'اسم يكتبه العضو بنفسه',
        );

        await page.locator('#member-gender').click();
        await page.getByRole('option', { name: 'ذكر' }).click();
        await page.locator('#member-marital-status').click();
        await page.getByRole('option').first().click();
        await page.locator('#family-size').fill('4');
        await page.locator('#housing-type').click();
        await page.getByRole('option', { name: 'ملك' }).click();
        await page.locator('#case-description').fill('وصف حالة تجريبي للمتصفح');
        await page.getByRole('button', { name: 'إرسال الطلب' }).click();

        await expect(page).toHaveURL(/\/done$/);
        await expect(page.getByText('تم استلام طلبك')).toBeVisible();

        await check(page, state.member.national_id, state.codes.flow);
        await expect(page.getByRole('alert')).toHaveText(FAILED);
    });
});

test.describe('one generation step, a history by date and the usage of each governorate', () => {
    test.use({ storageState: stateFile('manager') });

    test('has no quota button, generates a batch and lists it in the history', async ({
        page,
    }) => {
        await page.goto('/admin/intake-tickets');

        await expect(
            page.getByRole('button', { name: 'الحصة', exact: true }),
        ).toHaveCount(0);
        await expect(page.getByText(/المستعملة/).first()).toBeVisible();

        await page
            .getByRole('button', { name: 'توليد تذاكر' })
            .first()
            .click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel('عدد التذاكر').fill('2');
        await dialog
            .getByRole('button', { name: 'توليد', exact: true })
            .click();
        await expect(
            dialog.getByRole('button', { name: 'نسخ الكل' }),
        ).toBeVisible();
        await dialog.getByRole('button', { name: 'تم', exact: true }).click();

        await expect(
            page.getByRole('heading', { name: 'سجل التوليد، الأحدث أولاً' }),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'عرض التذاكر' }).first(),
        ).toBeVisible();
    });

    test('opens the tickets of one batch from the history', async ({
        page,
    }) => {
        await page.goto('/admin/intake-tickets');

        await page
            .getByRole('button', { name: 'عرض التذاكر' })
            .first()
            .click();

        await expect(page.getByText('تذاكر دفعة واحدة فقط')).toBeVisible();
    });
});
