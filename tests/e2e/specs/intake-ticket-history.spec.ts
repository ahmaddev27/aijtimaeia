import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { retryDownloadsOn429 } from '../support/downloads';

const history = seed().ticket_history;
const PAGE = `/admin/intake-tickets?governorate_id=${history.governorate_id}`;

test.describe('the history of intake tickets (super admin)', () => {
    test.use({ storageState: stateFile('super') });

    test('shows who generated, used and revoked each ticket', async ({
        page,
    }) => {
        await page.goto(PAGE);

        const used = page
            .getByRole('row')
            .filter({ hasText: history.person.name });

        await expect(used).toContainText(history.person.national_id);
        await expect(used).toContainText(`طلب رقم ${history.request_id}`);
        await expect(
            page.getByRole('row').filter({ hasText: 'تلقائياً' }),
        ).toContainText('ملاحظة سجل التذاكر');
    });

    test('filters by the id of whoever used a ticket', async ({ page }) => {
        await page.goto(PAGE);

        const person = page.getByLabel('هوية أو اسم من استعملها');

        await person.fill(history.person.national_id);
        await person.press('Enter');

        await expect(page).toHaveURL(/person=/);
        await expect(
            page.getByRole('row').filter({ hasText: history.person.name }),
        ).toHaveCount(1);
        await expect(
            page.getByRole('row').filter({ hasText: 'ملاحظة سجل التذاكر' }),
        ).toHaveCount(0);
    });

    test('opens the story of a ticket in the side panel', async ({ page }) => {
        await page.goto(PAGE);

        await page
            .getByRole('row')
            .filter({ hasText: history.person.name })
            .getByRole('button', { name: 'سجل التذكرة' })
            .click();

        const panel = page.getByRole('dialog');

        await expect(
            panel.getByText('استُعملت التذكرة في تقديم طلب'),
        ).toBeVisible();
        await expect(panel.getByText(/ولّد التذكرة ضمن دفعة/)).toBeVisible();
        await expect(panel.getByText(history.person.name)).toBeVisible();
    });

    test('downloads the log as an Excel file', async ({ page }) => {
        await page.goto(PAGE);

        await retryDownloadsOn429(page, /\/exports\/intake_tickets/);
        const downloaded = page.waitForEvent('download');

        await page.getByRole('button', { name: 'تصدير السجل Excel' }).click();
        const download = await downloaded;

        expect(download.suggestedFilename()).toMatch(
            /^intake-ticket-log.*\.xlsx$/,
        );
        expect(
            fs.readFileSync(await download.path()).subarray(0, 2).toString(),
        ).toBe('PK');
    });
});
