import fs from 'node:fs';
import { expect, test } from '@playwright/test';
import type { Download, Page, Response } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { retryDownloadsOn429 } from '../support/downloads';

const data = seed();
const field = data.field_correspondence;

const isCreate = (r: Response) =>
    r.request().method() === 'POST' &&
    new URL(r.url()).pathname === '/correspondences';

/** The tick box of a study on the list, found by its number (the aria-label is «تحديد 9060/2026»). */
const box = (page: Page, number: number) =>
    page.getByRole('checkbox', { name: new RegExp(`^تحديد ${number}/`) });

function expectPdf(download: Download, path: string) {
    expect(download.suggestedFilename()).toMatch(
        /^correspondence-\d+-\d+\.pdf$/,
    );
    expect(fs.readFileSync(path).subarray(0, 4).toString('latin1')).toBe(
        '%PDF',
    );
}

test.describe('field correspondence from the list (researcher)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('researcher') });

    test('lets two governorates be ticked together, then clears the selection when a filter changes', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=disbursed');
        await box(page, field.a1.number).check();

        await expect(box(page, field.b.number)).toBeEnabled();
        await expect(page.getByText('محافظة غير')).toHaveCount(0);
        await expect(box(page, field.a2.number)).toBeEnabled();
        await expect(
            page.getByRole('button', { name: 'إرسال مراسلة (1)' }),
        ).toBeVisible();

        await page.getByRole('combobox', { name: 'الحالة' }).click();
        await page.getByRole('option', { name: 'قيد الانتظار' }).click();

        await expect(
            page.getByRole('button', { name: /^إرسال مراسلة \(/ }),
        ).toHaveCount(0);
    });

    test('a pending study has no tick box', async ({ page }) => {
        await page.goto('/case-studies?status=pending');

        await expect(
            page.getByRole('checkbox', { name: /^تحديد \d+\// }),
        ).toHaveCount(0);
    });

    test('sends a group correspondence for two selected studies and downloads its PDF', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=disbursed');
        await box(page, field.a1.number).check();
        await box(page, field.a2.number).check();
        await page.getByRole('button', { name: 'إرسال مراسلة (2)' }).click();
        await expect(
            page.getByRole('button', { name: 'إنشاء وتنزيل' }),
            'confirm dialog',
        ).toBeVisible();

        await retryDownloadsOn429(page, /\/correspondences\/\d+\/pdf/);

        const created = page.waitForResponse(isCreate);
        const pdfResponse = page.waitForResponse((r) =>
            /\/correspondences\/\d+\/pdf$/.test(new URL(r.url()).pathname),
        );
        const downloaded = page.waitForEvent('download');

        await page.getByRole('button', { name: 'إنشاء وتنزيل' }).click();

        expect((await created).status(), 'create request').toBeLessThan(400);
        expect((await pdfResponse).status(), 'PDF request').toBe(200);

        const download = await downloaded;

        expectPdf(download, await download.path());
        await expect(page).toHaveURL(/\/case-studies\?/);
        await expect(
            page.getByText('تم إنشاء المراسلة رقم').first(),
        ).toBeVisible();
        await expect(box(page, field.a1.number)).not.toBeChecked();
        await expect(page.getByText('مراسلة رقم').first()).toBeVisible();
    });

    test('a study with a letter prints it from the row icon and cannot be ticked again', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=disbursed');

        await expect(box(page, field.a1.number)).toBeDisabled();
        await expect(
            page.getByRole('button', {
                name: new RegExp(`^إرسال مراسلة للدراسة ${field.a1.number}/`),
            }),
        ).toHaveCount(0);
        await retryDownloadsOn429(page, /\/correspondences\/\d+\/pdf/);

        const [response, download] = await Promise.all([
            page.waitForResponse((r) =>
                /\/correspondences\/\d+\/pdf$/.test(new URL(r.url()).pathname),
            ),
            page.waitForEvent('download'),
            page
                .getByRole('button', {
                    name: new RegExp(
                        `^طباعة مراسلة الدراسة ${field.a1.number}/`,
                    ),
                })
                .click(),
        ]);

        expect(response.status()).toBe(200);
        expectPdf(download, await download.path());
        await expect(page).toHaveURL(/\/case-studies\?/);
    });

    test('downloads a study letter from the row icon without opening the study', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=disbursed');
        await retryDownloadsOn429(page, /\/case-studies\/\d+\/letter/);

        const [response, download] = await Promise.all([
            page.waitForResponse((r) =>
                /\/case-studies\/\d+\/letter$/.test(new URL(r.url()).pathname),
            ),
            page.waitForEvent('download'),
            page
                .getByRole('button', {
                    name: new RegExp(`^طباعة دراسة الحالة ${field.a1.number}/`),
                })
                .click(),
        ]);

        expect(response.status()).toBe(200);
        expect(
            fs
                .readFileSync(await download.path())
                .subarray(0, 4)
                .toString('latin1'),
        ).toBe('%PDF');
        await expect(page).toHaveURL(/\/case-studies\?/);
    });

    test('sends an individual correspondence from the row icon and stays on the list', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=disbursed');
        await page
            .getByRole('button', {
                name: new RegExp(`^إرسال مراسلة للدراسة ${field.b.number}/`),
            })
            .click();

        await retryDownloadsOn429(page, /\/correspondences\/\d+\/pdf/);

        const created = page.waitForResponse(isCreate);
        const pdfResponse = page.waitForResponse((r) =>
            /\/correspondences\/\d+\/pdf$/.test(new URL(r.url()).pathname),
        );
        const downloaded = page.waitForEvent('download');

        await page.getByRole('button', { name: 'إنشاء وتنزيل' }).click();

        expect((await created).status(), 'create request').toBeLessThan(400);
        expect((await pdfResponse).status(), 'PDF request').toBe(200);
        const download = await downloaded;

        expectPdf(download, await download.path());
        await expect(page).toHaveURL(/\/case-studies\?/);
        await expect(
            page.getByText('تم إنشاء المراسلة رقم').first(),
        ).toBeVisible();
    });

    test('opens a pending study for editing from the row icon', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=pending');
        await page
            .getByRole('link', {
                name: new RegExp(
                    `^تعديل دراسة الحالة ${data.case_studies.duplicate.number}/`,
                ),
            })
            .click();

        await expect(page).toHaveURL(
            new RegExp(`/case-studies/${data.case_studies.duplicate.id}/edit$`),
        );
    });

    test('a pending study icon is off with its reason for someone who may not disburse', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=pending');

        // The researcher may not disburse, so the pending icons are off with the reason instead of a link.
        await expect(
            page.getByRole('link', { name: /^إرسال مراسلة للدراسة/ }),
        ).toHaveCount(0);
        await expect(
            page
                .getByRole('button', { name: /^إرسال مراسلة للدراسة/ })
                .first(),
        ).toBeDisabled();
    });

    test('the sidebar and the page call it «مراسلات الساحة»', async ({
        page,
    }) => {
        await page.goto('/correspondences');

        await expect(
            page.getByRole('heading', { name: 'مراسلات الساحة' }),
        ).toBeVisible();
    });
});

test.describe('field correspondence from the study page', () => {
    test.describe.configure({ mode: 'serial' });

    test.describe('approver', () => {
        test.use({ storageState: stateFile('approver') });

        test('disburses a pending study and then sends its letter', async ({
            page,
        }) => {
            await page.goto(`/case-studies/${field.pending.id}`);
            await page
                .getByRole('button', { name: 'إرسال مراسلة', exact: true })
                .click();

            await page.locator('#disburse-amount').fill('75');
            await page.locator('#disburse-currency').click();
            await page.getByRole('option', { name: 'دولار' }).click();
            await page
                .getByRole('button', { name: 'تأكيد الصرف', exact: true })
                .click();

            await expect(
                page.getByRole('button', { name: 'إنشاء وتنزيل' }),
                'confirm dialog',
            ).toBeVisible();
            await expect(page).toHaveURL(/\/case-studies\/\d+$/);

            await retryDownloadsOn429(page, /\/correspondences\/\d+\/pdf/);

            const created = page.waitForResponse(isCreate);
            const pdfResponse = page.waitForResponse((r) =>
                /\/correspondences\/\d+\/pdf$/.test(new URL(r.url()).pathname),
            );
            const downloaded = page.waitForEvent('download');

            await page.getByRole('button', { name: 'إنشاء وتنزيل' }).click();

            expect((await created).status(), 'create request').toBeLessThan(
                400,
            );
            expect((await pdfResponse).status(), 'PDF request').toBe(200);

            const download = await downloaded;

            expectPdf(download, await download.path());
            await expect(page).toHaveURL(/\/case-studies\/\d+$/);
            await expect(
                page.getByRole('button', { name: 'طباعة المراسلة' }),
            ).toBeVisible();
        });
    });

    test.describe('researcher', () => {
        test.use({ storageState: stateFile('researcher') });

        test('cannot disburse from here, so the button is off with the reason', async ({
            page,
        }) => {
            await page.goto(`/case-studies/${field.pending_ro.id}`);

            await expect(
                page.getByRole('button', { name: 'إرسال مراسلة', exact: true }),
            ).toBeDisabled();
            await expect(
                page
                    .getByText('الصرف من هنا يحتاج صلاحية اعتماد الصرف')
                    .first(),
            ).toBeVisible();
        });
    });
});

test.describe('row actions of the studies list (manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('deletes a pending study from the row icon and stays on the filtered list', async ({
        page,
    }) => {
        const study = data.case_studies.list_delete;
        const icon = page.getByRole('button', {
            name: new RegExp(`^حذف دراسة الحالة ${study.number}/`),
        });

        await page.goto('/case-studies?status=pending&per_page=25');
        await icon.click();
        await page.getByRole('button', { name: 'حذف', exact: true }).click();

        await expect(icon).toHaveCount(0);
        await expect(page).toHaveURL(/status=pending/);
        await expect(page).toHaveURL(/per_page=25/);
    });

    test('a disbursed study has its edit icon off and its delete icon on for a user who may revert', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=disbursed');

        await expect(
            page
                .getByRole('button', { name: /^تعديل دراسة الحالة/ })
                .first(),
        ).toBeDisabled();
        await expect(
            page.getByRole('button', { name: /^حذف دراسة الحالة/ }).first(),
        ).toBeEnabled();
    });

    test('deleting a disbursed study asks for a reason and says the amount returns to the budget', async ({
        page,
    }) => {
        const study = data.case_studies.paid_delete;
        const icon = page.getByRole('button', {
            name: new RegExp(`^حذف دراسة الحالة ${study.number}/`),
        });

        await page.goto('/case-studies?status=disbursed&per_page=100');
        await icon.click();

        const dialog = page.getByRole('alertdialog');
        await expect(dialog).toContainText('إلى الموازنة التي صُرف منها');
        await expect(dialog).toContainText('مراسلتها');

        const confirm = dialog.getByRole('button', {
            name: 'حذف',
            exact: true,
        });
        await expect(confirm).toBeDisabled();

        await dialog.getByLabel('سبب الحذف').fill('رفض صاحب الحالة المساعدة');
        await confirm.click();

        await expect(icon).toHaveCount(0);
        await expect(page).toHaveURL(/status=disbursed/);
    });

    for (const width of [1280, 1366, 1536]) {
        test(`the four icons stay on one line and the table fits at ${width}px`, async ({
            page,
        }, testInfo) => {
            await page.setViewportSize({ width, height: 800 });
            await page.goto('/case-studies?status=disbursed');

            const actions = page
                .locator('table [data-slot="row-actions"]')
                .first();
            await expect(actions).toBeVisible();

            const tops = await actions.evaluate((row) =>
                [...row.children].map((icon) =>
                    Math.round(icon.getBoundingClientRect().top),
                ),
            );
            const hidden = await page
                .locator('table')
                .first()
                .evaluate(
                    ({ parentElement: frame }) =>
                        (frame?.scrollWidth ?? 0) - (frame?.clientWidth ?? 0),
                );

            await testInfo.attach(`case-studies-${width}`, {
                body: await page.screenshot(),
                contentType: 'image/png',
            });
            expect(tops).toHaveLength(4);
            expect(new Set(tops).size, 'lines of icons').toBe(1);
            expect(hidden, 'pixels behind a sideways scroll').toBe(0);
        });
    }
});
