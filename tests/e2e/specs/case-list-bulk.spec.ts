import { expect, test } from '@playwright/test';
import type { Page, Response } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { retryDownloadsOn429 } from '../support/downloads';

const field = seed().field_correspondence;

const isCreate = (r: Response) =>
    r.request().method() === 'POST' &&
    new URL(r.url()).pathname === '/correspondences';

/** The tick box of a study on the list, found by its number. */
const box = (page: Page, number: number) =>
    page.getByRole('checkbox', { name: new RegExp(`^تحديد ${number}/`) });

test.describe('case list bulk actions and page size (manager)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('manager') });

    test('one letter for studies of two governorates', async ({ page }) => {
        await page.goto('/case-studies?status=disbursed&per_page=200');
        await box(page, field.mix_a.number).check();
        await box(page, field.mix_b.number).check();

        await page.getByRole('button', { name: 'إرسال مراسلة (2)' }).click();
        await retryDownloadsOn429(page, /\/correspondences\/\d+\/pdf/);

        const created = page.waitForResponse(isCreate);
        const downloaded = page.waitForEvent('download');

        await page.getByRole('button', { name: 'إنشاء وتنزيل' }).click();

        expect((await created).status(), 'create request').toBeLessThan(400);
        expect((await downloaded).suggestedFilename()).toMatch(/\.pdf$/);
        await expect(
            page.getByText('تم إنشاء المراسلة رقم').first(),
        ).toBeVisible();
    });

    test('deletes two pending studies in one step', async ({ page }) => {
        await page.goto('/case-studies?status=pending&per_page=200');
        await box(page, field.del_a.number).check();
        await box(page, field.del_b.number).check();

        await expect(
            page.getByRole('button', { name: 'حذف المحدد (2)' }),
        ).toBeVisible();
        await page.getByRole('button', { name: 'حذف المحدد (2)' }).click();

        const dialog = page.getByRole('alertdialog');
        await expect(dialog).toContainText('حذف 2 دراسة؟');
        await dialog.getByRole('button', { name: 'حذف', exact: true }).click();

        await expect(box(page, field.del_a.number)).toHaveCount(0);
        await expect(box(page, field.del_b.number)).toHaveCount(0);
        await expect(page.getByText('حُذفت 2 دراسة').first()).toBeVisible();
        await expect(page).toHaveURL(/status=pending/);
    });

    test('the page size can be changed and stays in the address', async ({
        page,
    }) => {
        await page.goto('/case-studies?status=disbursed');
        await page
            .getByRole('combobox', { name: 'عدد الصفوف في الصفحة' })
            .click();
        await page.getByRole('option', { name: '200 صف' }).click();

        await expect(page).toHaveURL(/per_page=200/);
        await expect(page).toHaveURL(/status=disbursed/);
    });

    for (const [width, height] of [
        [1280, 720],
        [360, 740],
    ]) {
        test(`the page-size list opens inside the window at the bottom of the page (${width}px)`, async ({
            page,
        }) => {
            await page.setViewportSize({ width, height });
            await page.goto('/case-studies?per_page=25');
            await page.evaluate(() =>
                window.scrollTo(0, document.body.scrollHeight),
            );

            const trigger = page.getByRole('combobox', {
                name: 'عدد الصفوف في الصفحة',
            });
            await trigger.scrollIntoViewIfNeeded();
            await trigger.click();

            const option = page.getByRole('option', { name: '200 صف' });
            await expect(option).toBeInViewport();
            await option.click();

            await expect(page).toHaveURL(/per_page=200/);
        });
    }
});
