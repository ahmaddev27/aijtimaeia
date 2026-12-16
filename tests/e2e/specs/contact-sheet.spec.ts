import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { retryDownloadsOn429 } from '../support/downloads';

const XLSX = 'spreadsheetml.sheet';

test.describe('monthly contact sheet (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('opens the dialog, states the date rule and downloads the twelve-column file', async ({
        page,
    }) => {
        await page.goto('/case-studies');
        await page.getByRole('button', { name: 'كشف شهري' }).click();

        const note = page.getByTestId('sheet-note');
        await expect(note).toContainText('تاريخ الكتاب');
        await expect(note).toContainText(
            'الاسم ورقم الهوية ورقم الجوال والمحافظة والقاطع والمنطقة والمهمة والمبلغ والعملة واليوم والتاريخ والجهة المرسلة فقط',
        );

        await retryDownloadsOn429(page, /\/exports\/case_study_contact_sheet/);

        // Two downloads of one user at once answer 429, so this test downloads once.
        const [download, response] = await Promise.all([
            page.waitForEvent('download'),
            page.waitForResponse((r) => /\/exports\/case_study_contact_sheet/.test(r.url())),
            page.getByRole('button', { name: 'تنزيل الكشف' }).click(),
        ]);

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain(XLSX);
        expect(download.suggestedFilename()).toMatch(
            /^case-studies-contact-sheet-.*\.xlsx$/,
        );
        expect(
            fs.readFileSync(await download.path()).subarray(0, 4),
        ).toEqual(Buffer.from([0x50, 0x4b, 0x03, 0x04]));
    });
});

test.describe('monthly contact sheet without the permissions (reports viewer)', () => {
    test.use({ storageState: stateFile('reports') });

    test('is refused with 403', async ({ page }) => {
        const response = await page.request.get(
            '/exports/case_study_contact_sheet?month=2025-01',
        );

        expect(response.status()).toBe(403);
    });
});
