import type { Page } from '@playwright/test';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { expectActionBarOnTabBar } from '../support/action-bar';
import { capture } from '../support/capture';
import { seed } from '../support/data';
import { fakeNationalId } from '../support/fake-id';
import { buildXlsx } from '../support/xlsx';

const data = seed();

/** Ten digits that are new on every run, so that the file always differs from what the registry holds. */
const fakePhone = (offset: number) =>
    `059${String(Date.now() + offset).slice(-7)}`;

/** A family name that is new on every run: an earlier run added the last one to the registry. */
function newName(): string {
    const letters = 'بتجدرسطعفك';
    const family = [...String(Date.now()).slice(-6)]
        .map((digit) => letters[Number(digit)])
        .join('');

    return `شادي مأمون ال${family}`;
}

async function preview(page: Page, rows: string[][]) {
    await page.goto('/saved-lists/create');
    await page.getByLabel('ملف Excel').setInputFiles({
        name: 'list.xlsx',
        mimeType:
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        buffer: buildXlsx('الكشف', rows),
    });
    await page.getByRole('button', { name: 'فحص الأسماء' }).click();
    await expect(
        page.getByRole('heading', { name: 'نتيجة الفحص' }),
    ).toBeVisible();
}

const overflow = (page: Page) =>
    page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );

/** One of the counts above the rows, which also filter them. */
const count = (page: Page, label: string, total: number) =>
    page.getByRole('button', { name: new RegExp(`^${label}\\s*${total}$`) });

/** Opens the differences of a row, answers, and waits for the row to be settled. */
async function settle(page: Page, row: number, answer: string) {
    const open = page.getByRole('button', {
        name: `مراجعة الاختلاف، السطر ${row}`,
    });
    await open.click();
    await page.getByRole('dialog').getByRole('button', { name: answer }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(open).toBeHidden();
}

test.describe('saved lists (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('finds the people of a file that holds names only, at 360px', async ({
        page,
    }, testInfo) => {
        const { known, near } = data.saved_lists;

        await page.setViewportSize({ width: 360, height: 740 });
        await preview(page, [['الاسم'], [known.name], [near.name]]);

        await expect(page.getByText('عدد الأسماء في الملف: 2.')).toBeVisible();
        // Said only when a row is not simply found.
        await expect(page.getByText('الحفظ لا يغير شيئاً')).toBeHidden();
        expect(await overflow(page)).toBeLessThanOrEqual(0);
        await expectActionBarOnTabBar(page);
        await capture(page, testInfo, 'saved-list-preview-phone-end');
        await capture(page, testInfo, 'saved-list-preview-phone', true);
    });

    test('saves a list, settles what differs and adds who is missing', async ({
        page,
    }, testInfo) => {
        const { known, near } = data.saved_lists;
        const listName = `كشف المتصفح ${Date.now()}`;
        const phone = fakePhone(0);

        await preview(page, [
            ['الاسم', 'رقم الهوية', 'الجوال'],
            [known.name, known.national_id, phone],
            [near.name, '', fakePhone(1)],
            [newName(), fakeNationalId(), fakePhone(2)],
        ]);
        await page.getByLabel('اسم الكشف').fill(listName);
        await capture(page, testInfo, 'saved-list-preview-desktop', true);
        await page.getByRole('button', { name: 'حفظ الكشف' }).click();
        await expect(page).toHaveURL(/\/saved-lists\/\d+$/);
        await expect(
            page.getByRole('heading', { name: listName }),
        ).toBeVisible();
        await expect(count(page, 'بياناته مختلفة', 2)).toBeVisible();
        await expect(count(page, 'غير موجود في الهيكل', 1)).toBeVisible();
        await capture(page, testInfo, 'saved-list-show-desktop', true);

        await page.setViewportSize({ width: 360, height: 740 });
        expect(await overflow(page)).toBeLessThanOrEqual(0);
        await capture(page, testInfo, 'saved-list-show-phone', true);
        await page
            .getByRole('button', { name: 'مراجعة الاختلاف، السطر 2' })
            .click();
        await expect(
            page.getByRole('button', { name: 'اعتماد بيانات الملف' }),
        ).toBeEnabled();
        expect(await overflow(page)).toBeLessThanOrEqual(0);
        await capture(page, testInfo, 'saved-list-differences-phone');
        await page.keyboard.press('Escape');

        await settle(page, 2, 'اعتماد بيانات الملف');
        await settle(page, 3, 'إبقاء بيانات الهيكل');

        await page
            .getByRole('button', {
                name: 'إضافة غير الموجودين إلى الهيكل (1)',
            })
            .click();
        await page
            .getByRole('alertdialog')
            .getByRole('button', { name: 'إضافة' })
            .click();
        await expect(count(page, 'موجود في الهيكل', 3)).toBeVisible();

        await page.goto(`/persons/${known.id}`);
        await expect(page.getByText(phone).first()).toBeVisible();
    });
});

test.describe('saved lists without the permission (viewer)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('answers 403', async ({ page }) => {
        const response = await page.goto('/saved-lists');

        expect(response?.status()).toBe(403);
    });
});
