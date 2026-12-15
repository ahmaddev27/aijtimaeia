import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { retryDownloadsOn429 } from '../support/downloads';

const data = seed();
const XLSX = 'spreadsheetml.sheet';

test.describe('persons export (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('downloads an xlsx file for the current search', async ({ page }) => {
        await page.goto('/persons');
        await expect(
            page.getByRole('button', { name: 'تصدير Excel' }),
        ).toBeDisabled();

        await page
            .locator('#person-search')
            .fill(data.persons.hamza.national_id);
        await expect(
            page.getByRole('link', { name: data.persons.hamza.name }),
        ).toBeVisible();

        await retryDownloadsOn429(page, /\/persons\/export/);

        const [download, response] = await Promise.all([
            page.waitForEvent('download'),
            page.waitForResponse((r) => /\/export/.test(r.url())),
            page.getByRole('button', { name: 'تصدير Excel' }).click(),
        ]);

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain(XLSX);
        expect(download.suggestedFilename()).toMatch(/\.xlsx$/);
        expect(
            fs.readFileSync(await download.path()).subarray(0, 4),
        ).toEqual(Buffer.from([0x50, 0x4b, 0x03, 0x04]));
    });
});

test.describe('persons export without the permission (approver)', () => {
    test.use({ storageState: stateFile('approver') });

    test('the page has no export button', async ({ page }) => {
        await page.goto('/persons');

        await expect(
            page.getByRole('button', { name: 'تصدير Excel' }),
        ).toHaveCount(0);
    });
});
