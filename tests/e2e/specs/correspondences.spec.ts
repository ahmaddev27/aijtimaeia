import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Download } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { retryDownloadsOn429 } from '../support/downloads';

const data = seed();

function expectPdf(download: Download, path: string) {
    expect(download.suggestedFilename()).toMatch(
        /^correspondence-\d+-\d+\.pdf$/,
    );
    expect(fs.readFileSync(path).subarray(0, 4).toString('latin1')).toBe(
        '%PDF',
    );
}

test.describe('correspondences (researcher)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('researcher') });

    test('prints an individual correspondence from the study page', async ({
        page,
    }) => {
        await page.goto(`/case-studies/${data.case_studies.corr_one.id}`);
        await page
            .getByRole('button', { name: 'إرسال مراسلة', exact: true })
            .click();

        // Each step is awaited on its own, so a failure names the step (the create, the PDF request or the save).
        await retryDownloadsOn429(page, /\/correspondences\/\d+\/pdf/);

        const created = page.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname === '/correspondences',
        );
        const pdfResponse = page.waitForResponse((r) =>
            /\/correspondences\/\d+\/pdf$/.test(new URL(r.url()).pathname),
        );
        const downloaded = page.waitForEvent('download');

        await page.getByRole('button', { name: 'إنشاء وتنزيل' }).click();

        expect((await created).status(), 'create request').toBeLessThan(400);
        const pdfStatus = (await pdfResponse).status();
        expect(pdfStatus, 'PDF request').toBe(200);

        const download = await downloaded;

        expectPdf(download, await download.path());
        await expect(page).toHaveURL(/\/case-studies\/\d+$/);
        await expect(
            page.getByText('تم إنشاء المراسلة رقم').first(),
        ).toBeVisible();
    });

    test('creates a group correspondence from the picker and reprints it from the list', async ({
        page,
    }) => {
        await page.goto('/correspondences/create');
        await page.getByRole('combobox', { name: 'المحافظة' }).click();
        await page.getByRole('option', { name: data.governorates.a }).click();
        // The currency pick builds its query from the page props, so the governorate visit has to land first.
        await page.waitForURL(/governorate_id=\d+/);
        await page.getByRole('combobox', { name: 'العملة' }).click();
        await page.getByRole('option', { name: 'دولار' }).click();

        await expect(
            page.getByText(data.persons.corr_two.name).first(),
        ).toBeVisible();
        await expect(
            page.getByText(data.persons.corr_three.name).first(),
        ).toBeVisible();

        // Only these two: the other studies of the governorate belong to other specs and must keep no letter.
        for (const study of [
            data.case_studies.corr_two,
            data.case_studies.corr_three,
        ]) {
            await page
                .getByRole('checkbox', {
                    name: new RegExp(`^تحديد ${study.number}/`),
                })
                .first()
                .check();
        }

        await page.getByRole('button', { name: /^إنشاء المراسلة/ }).click();
        await expect(
            page.getByRole('button', { name: 'إنشاء وتنزيل' }),
            'confirm dialog',
        ).toBeVisible();

        // Each step is awaited on its own, so a failure names the step (the create, the PDF request or the save).
        await retryDownloadsOn429(page, /\/correspondences\/\d+\/pdf/);

        const created = page.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname === '/correspondences',
        );
        const pdfResponse = page.waitForResponse((r) =>
            /\/correspondences\/\d+\/pdf$/.test(new URL(r.url()).pathname),
        );
        const downloaded = page.waitForEvent('download');

        await page.getByRole('button', { name: 'إنشاء وتنزيل' }).click();

        expect((await created).status(), 'create request').toBeLessThan(400);
        await expect(page, 'after create').toHaveURL(/\/correspondences$/);

        expect((await pdfResponse).status(), 'PDF request').toBe(200);

        const download = await downloaded;

        expectPdf(download, await download.path());

        const [again] = await Promise.all([
            page.waitForEvent('download'),
            page.getByRole('button', { name: 'إعادة طباعة' }).first().click(),
        ]);
        expectPdf(again, await again.path());
    });
});

test.describe('correspondences (no permission)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('shows no correspondences page', async ({ page }) => {
        const response = await page.goto('/correspondences');

        expect(response?.status()).toBe(403);
    });
});
