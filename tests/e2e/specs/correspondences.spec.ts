import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Download, Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import {
    confirmLetter,
    goBackFromLetter,
    saveAndPrint,
} from '../support/letters';

const data = seed();

/** With a name, the file stays in the output folder, so that the print can be looked at. */
async function expectPdf(download: Download, keepAs?: string) {
    expect(download.suggestedFilename()).toMatch(
        /^correspondence-\d+-\d+\.pdf$/,
    );
    expect(
        fs
            .readFileSync(await download.path())
            .subarray(0, 4)
            .toString('latin1'),
    ).toBe('%PDF');

    if (keepAs !== undefined) {
        await download.saveAs(test.info().outputPath(`letter-${keepAs}.pdf`));
    }
}

/** «تحميل Word» of the open page: a .docx is a zip, so its first bytes are PK. */
async function expectWord(page: Page, keepAs: string) {
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: 'تحميل Word' }).first().click(),
    ]);

    expect(download.suggestedFilename()).toMatch(
        /^correspondence-\d+-\d+\.docx$/,
    );
    expect(
        fs
            .readFileSync(await download.path())
            .subarray(0, 2)
            .toString('latin1'),
    ).toBe('PK');
    await download.saveAs(test.info().outputPath(`letter-${keepAs}.docx`));
}

test.describe('correspondences (researcher)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('researcher') });

    test('edits an individual letter and prints it again under its number', async ({
        page,
    }) => {
        test.slow();
        await page.goto(`/case-studies/${data.case_studies.corr_one.id}`);
        await page
            .getByRole('button', { name: 'إرسال مراسلة', exact: true })
            .click();
        await confirmLetter(page);
        await expect(
            page.getByText('تم إنشاء المراسلة رقم').first(),
        ).toBeVisible();

        const address = page.url();
        const text = page.getByLabel('تفاصيل الوضع');

        // The server drops the closing mark, and the box takes what was stored.
        await text.fill('وضع تجريبي أول.');
        await expectPdf(await saveAndPrint(page), 'individual');
        await expect(text).toHaveValue('وضع تجريبي أول');
        await expect(page.getByText(/محفوظة/).first()).toBeVisible();
        await expectWord(page, 'individual');

        await text.fill('وضع تجريبي ثان');
        await expectPdf(await saveAndPrint(page));
        await expect(page).toHaveURL(address);

        // Cleared: the letter prints dotted lines and the box stays empty.
        await text.fill('');
        await expectPdf(await saveAndPrint(page), 'dotted');
        await expect(text).toHaveValue('');

        await goBackFromLetter(page);
        await expect(page).toHaveURL(
            new RegExp(`/case-studies/${data.case_studies.corr_one.id}$`),
        );
        await expect(
            page.getByRole('link', { name: 'تعديل المراسلة' }),
        ).toBeVisible();
    });

    test('creates a group correspondence from the picker, types a role and reprints it from the list', async ({
        page,
    }) => {
        test.slow();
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
        await confirmLetter(page);

        const list = page.getByRole('list', { name: 'صفات الأسماء' });
        const role = list.getByRole('textbox', {
            name: `صفة ${data.persons.corr_two.name}`,
        });

        await role.fill('متطوع تجريبي');
        await expectPdf(await saveAndPrint(page), 'group');
        await expect(role).toHaveValue('متطوع تجريبي');

        // A phone: nothing scrolls sideways and every name has exactly one field.
        await page.setViewportSize({ width: 360, height: 740 });
        await expect(list.getByRole('textbox')).toHaveCount(2);
        await expect(role).toBeVisible();
        expect(
            await page.evaluate(
                () =>
                    document.documentElement.scrollWidth -
                    document.documentElement.clientWidth,
            ),
        ).toBeLessThanOrEqual(0);
        await page.setViewportSize({ width: 1280, height: 720 });

        // The picker is not a page to come back to, so the way back is the list of letters.
        await goBackFromLetter(page);
        await expect(page).toHaveURL(/\/correspondences$/);

        const [again] = await Promise.all([
            page.waitForEvent('download'),
            page.getByRole('button', { name: 'إعادة طباعة' }).first().click(),
        ]);
        await expectPdf(again);
        await expectWord(page, 'group');
    });
});

test.describe('correspondences (no permission)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('shows no correspondences page', async ({ page }) => {
        const response = await page.goto('/correspondences');

        expect(response?.status()).toBe(403);
    });

    test('refuses the page that edits a letter', async ({ page }) => {
        // The seeded database holds its first letter before any spec runs.
        const response = await page.goto('/correspondences/1/edit');

        expect(response?.status()).toBe(403);
    });
});
