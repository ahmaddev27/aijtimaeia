import fs from 'node:fs';
import type { Page } from '@playwright/test';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { expectActionBarOnTabBar } from '../support/action-bar';
import { capture } from '../support/capture';
import { seed } from '../support/data';
import { buildXlsx, readXlsx } from '../support/xlsx';

const data = seed();

/** A list of names only: paid once, never paid, and a name two people carry. */
async function checkNames(page: Page) {
    const { paid, unpaid, twin } = data.sheet_check;

    await page.goto('/sheet-check');
    await page.getByLabel('ملف Excel').setInputFiles({
        name: 'list.xlsx',
        mimeType:
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        buffer: buildXlsx('الكشف', [
            ['الاسم'],
            [paid.name],
            [unpaid.name],
            [twin.name],
        ]),
    });
    await page.getByRole('button', { name: 'فحص الكشف' }).click();
}

function status(page: Page) {
    return page.getByRole('status').filter({ hasText: 'اكتمل الفحص' });
}

test.describe('sheet check (researcher)', () => {
    test.use({ storageState: stateFile('researcher') });

    test('answers a list of names, takes a choice and downloads the result', async ({
        page,
    }) => {
        const { paid, unpaid, twin } = data.sheet_check;

        await checkNames(page);
        await expect(status(page)).toContainText(
            'استلم 1، لم يستلم 1، يحتاج تأكيد 1، غير موجود 0',
        );
        const received = page.getByRole('row').filter({ hasText: paid.name });
        await expect(received).toContainText(String(paid.number));
        await expect(received).toContainText('10-03-2025');
        await expect(received).toContainText('120.00');

        await page.getByRole('button', { name: /^اختر الشخص/ }).click();
        await page
            .getByRole('radio', { name: new RegExp(twin.national_id) })
            .check();
        await page.getByRole('button', { name: /^تحديث النتيجة/ }).click();
        await expect(status(page)).toContainText(
            'استلم 2، لم يستلم 1، يحتاج تأكيد 0، غير موجود 0',
        );

        const download = page.waitForEvent('download');
        await page.getByRole('button', { name: 'تنزيل Excel' }).click();
        const sheets = readXlsx(fs.readFileSync(await (await download).path()));

        expect(sheets.map((sheet) => sheet.name)).toEqual([
            'استلم',
            'لم يستلم',
        ]);
        const [paidSheet, unpaidSheet] = sheets.map((sheet) =>
            sheet.rows.flat().join('\n'),
        );
        expect(paidSheet).toContain(paid.name);
        expect(paidSheet).toContain(twin.national_id);
        expect(paidSheet).not.toContain(unpaid.name);
        expect(unpaidSheet).toContain(unpaid.name);
        expect(unpaidSheet).not.toContain(paid.name);
    });

    test('fits a 360px phone without scrolling sideways', async ({
        page,
    }, testInfo) => {
        await page.setViewportSize({ width: 360, height: 740 });
        await checkNames(page);
        await expect(status(page)).toContainText('استلم 1');
        await page.getByRole('button', { name: /^اختر الشخص/ }).click();
        await expect(page.getByRole('radio').first()).toBeVisible();

        const overflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        expect(overflow).toBeLessThanOrEqual(0);
        await expectActionBarOnTabBar(page);
        await capture(page, testInfo, 'sheet-check-phone-end');
        await capture(page, testInfo, 'sheet-check-phone', true);
    });
});

test.describe('sheet check without the permission (viewer)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('answers 403', async ({ page }) => {
        const response = await page.goto('/sheet-check');

        expect(response?.status()).toBe(403);
    });
});
