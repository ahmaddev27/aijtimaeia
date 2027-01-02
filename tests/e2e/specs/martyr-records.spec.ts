import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';
import { EMPTY_SESSION } from '../support/session';

// The public link answers on its own host name (see intake.spec.ts).
const PUBLIC = process.env.INTAKE_URL ?? 'http://localhost:8000';
const PHONE = { width: 360, height: 740 };
const ONCE = 'مرة واحدة فقط';

const data = seed();

/** Letters only and new on every run, as the name rules and the search expect. */
function inventedName(): string {
    const letters = 'بتجدرسطعفك';
    const family = [...String(Date.now()).slice(-6)]
        .map((digit) => letters[Number(digit)])
        .join('');

    return `مازن نبيل سامر ال${family}`;
}

const fakePhone = () => `059${String(Date.now()).slice(-7)}`;

async function lookup(page: Page, nationalId: string) {
    await page.goto(`${PUBLIC}/martyrs`);
    await page.locator('#martyr-national-id').fill(nationalId);
    await page.getByRole('button', { name: 'متابعة' }).click();
}

async function choose(page: Page, id: string, name: string | RegExp) {
    await page.locator(`#${id}`).click();
    await page
        .getByRole('option', { name, exact: typeof name === 'string' })
        .first()
        .click();
}

async function fill(page: Page, values: Record<string, string>) {
    for (const [id, value] of Object.entries(values)) {
        await page.locator(`#${id}`).fill(value);
    }
}

async function fillRecord(page: Page) {
    await fill(page, {
        'martyr-birth_date': '01-02-1985',
        'martyr-martyrdom_date': '03-04-2024',
    });
    await choose(page, 'martyr-gender', 'ذكر');
    await choose(page, 'martyr-marital_status', /^متزوج/);
    await choose(page, 'martyr-is_employed', 'لا');
    await choose(page, 'martyr-governorate_id', data.governorates.a);
    await choose(page, 'martyr-rank', 'عضو قاطع');
    await fill(page, {
        'martyr-agent_name': 'وكيل تجريبي',
        'martyr-agent_relation': 'أخ',
        'martyr-agent_phone': fakePhone(),
    });
    await choose(page, 'martyr-info_source', 'أحد أفراد الأسرة');
    await choose(page, 'martyr-housing_status', 'نزوح');
    await choose(page, 'martyr-before_governorate_id', data.governorates.a);
    await choose(page, 'martyr-family_governorate_id', data.governorates.b);
    await fill(page, {
        'martyr-address': 'عنوان تجريبي',
        'martyr-before_area': 'منطقة تجريبية',
        'martyr-family_area': 'منطقة أخرى تجريبية',
    });
}

async function fillChild(page: Page) {
    await page.locator('#martyr-children-count').fill('1');
    await fill(page, {
        'martyr-children-0-full_name': 'ابنة تجريبية',
        'martyr-children-0-birth_date': '05-06-2015',
    });
    await choose(page, 'martyr-children-0-gender', 'أنثى');
    await choose(page, 'martyr-children-0-health_status', 'معافى');
}

test.describe('martyr records: the family updates once, staff approve', () => {
    test.use({ storageState: stateFile('manager') });

    test('lookup, fill on a phone, send once, approve', async ({
        page,
        browser,
    }) => {
        const nationalId = fakeNationalId();
        const name = inventedName();

        await page.goto('/martyrs/create');
        await page.locator('#martyr-full_name').fill(name);
        await page.locator('#martyr-national_id').fill(nationalId);
        await page.getByRole('button', { name: 'حفظ' }).click();
        await expect(page).not.toHaveURL(/\/create$/);

        const context = await browser.newContext({
            viewport: PHONE,
            locale: 'ar',
            storageState: EMPTY_SESSION,
        });
        const family = await context.newPage();

        await lookup(family, nationalId);
        await expect(family).toHaveURL(/\/martyrs\/form$/);
        await expect(family.locator('#martyr-full_name')).toHaveValue(name);
        await expect(family.locator('#martyr-national_id')).toHaveValue(
            nationalId,
        );
        await expect(family.getByText(ONCE).first()).toBeVisible();
        await expect(family.getByText('ناقص').first()).toBeVisible();
        expect(
            await family.evaluate(
                () =>
                    document.documentElement.scrollWidth -
                    document.documentElement.clientWidth,
            ),
        ).toBeLessThanOrEqual(0);

        await fillRecord(family);
        await fillChild(family);
        await family.getByRole('button', { name: 'إرسال التحديث' }).click();
        await family.getByRole('button', { name: 'تأكيد الإرسال' }).click();
        await expect(family).toHaveURL(/\/martyrs\/done$/);
        await expect(family.getByText('وصلنا تحديثكم')).toBeVisible();

        await lookup(family, nationalId);
        await expect(family.getByRole('alert')).toContainText(ONCE);
        await context.close();

        await page.goto(`/martyrs?q=${nationalId}`);
        await page.getByRole('link', { name }).first().click();
        await expect(page.getByText('ابنة تجريبية')).toBeVisible();
        await page
            .getByRole('button', { name: 'اعتماد', exact: true })
            .click();
        await page.getByRole('button', { name: 'تأكيد الاعتماد' }).click();
        await expect(page.getByText('محدّث').first()).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'رفض التحديث' }),
        ).toHaveCount(0);
    });
});

test('an id that is not stored gets «غير موجود» only', async ({ page }) => {
    await lookup(page, fakeNationalId());

    await expect(page.getByRole('alert')).toContainText('غير موجود');
    await expect(page).not.toHaveURL(/\/form$/);
});
