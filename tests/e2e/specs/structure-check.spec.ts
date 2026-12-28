import fs from 'node:fs';
import type { Page } from '@playwright/test';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { expectActionBarOnTabBar } from '../support/action-bar';
import { capture } from '../support/capture';
import { seed } from '../support/data';
import { buildXlsx, readXlsx } from '../support/xlsx';

const data = seed();
const UNKNOWN = 'وسيم كنعان الزنبقي';

/** A known person written in the other governorate, and a name nobody has. */
async function checkList(page: Page) {
    const { known } = data.structure_check;

    await page.goto('/structure-check');
    await page.getByLabel('ملف Excel').setInputFiles({
        name: 'list.xlsx',
        mimeType:
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        buffer: buildXlsx('الكشف', [
            ['الاسم', 'الهوية', 'المحافظة'],
            [known.name, known.national_id, data.governorates.b],
            [UNKNOWN, '', data.governorates.a],
        ]),
    });
    await page.getByRole('button', { name: 'فحص الكشف' }).click();
}

function status(page: Page) {
    return page.getByRole('status').filter({ hasText: 'اكتمل الفحص' });
}

test.describe('structure check (manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('reports the differences, filters them and downloads the report', async ({
        page,
    }) => {
        const { known } = data.structure_check;

        await checkList(page);
        await expect(status(page)).toContainText(
            'مطابق 0، فيه اختلاف 1، غير موجود 1، يحتاج اختيار 0',
        );
        const differing = page.getByRole('row').filter({ hasText: known.name });
        await expect(differing).toContainText(data.governorates.a);
        await expect(differing).toContainText(data.governorates.b);

        await page.getByRole('button', { name: /^اختلاف المحافظة/ }).click();
        await expect(
            page.getByRole('row').filter({ hasText: UNKNOWN }),
        ).toHaveCount(0);

        const download = page.waitForEvent('download');
        await page.getByRole('button', { name: 'تنزيل Excel' }).click();
        const sheets = readXlsx(fs.readFileSync(await (await download).path()));

        expect(sheets.map((sheet) => sheet.name)).toEqual([
            'الملخص',
            'كل الأسطر',
            'الاختلافات',
            'غير موجود في الهيكل',
        ]);
        expect(sheets[2].rows.flat().join('\n')).toContain(known.name);
        expect(sheets[3].rows.flat().join('\n')).toContain(UNKNOWN);
    });

    test('fits a 360px phone without scrolling sideways', async ({
        page,
    }, testInfo) => {
        await page.setViewportSize({ width: 360, height: 740 });
        await checkList(page);
        await expect(status(page)).toContainText('فيه اختلاف 1');

        const overflow = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        expect(overflow).toBeLessThanOrEqual(0);
        await expectActionBarOnTabBar(page);
        await capture(page, testInfo, 'structure-check-phone-end');
        await capture(page, testInfo, 'structure-check-phone', true);
    });
});

test.describe('structure check without the export permission (viewer)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('checks a sheet but offers no download', async ({ page }) => {
        await checkList(page);

        await expect(status(page)).toContainText('فيه اختلاف 1');
        await expect(
            page.getByRole('button', { name: 'تنزيل Excel' }),
        ).toHaveCount(0);
    });
});
