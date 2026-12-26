import { expect } from '@playwright/test';
import type { Download, Page } from '@playwright/test';
import { retryDownloadsOn429 } from './downloads';

/** The page a new letter opens on. */
export const LETTER_PAGE = /\/correspondences\/\d+\/edit$/;

const PDF_PATH = /\/correspondences\/\d+\/pdf$/;

/** Both ways a letter is created: for studies, and for a humanitarian case. */
const CREATE_PATH =
    /^\/(correspondences|external-cases\/\d+\/correspondence)$/;

/** Confirms the creation dialog, which is open, and waits for the new letter's page. */
export async function confirmLetter(page: Page): Promise<void> {
    const created = page.waitForResponse(
        (r) =>
            r.request().method() === 'POST' &&
            CREATE_PATH.test(new URL(r.url()).pathname),
    );

    await page.getByRole('button', { name: 'إنشاء ومتابعة' }).click();

    expect((await created).status(), 'create request').toBeLessThan(400);
    await expect(page, 'after create').toHaveURL(LETTER_PAGE);
}

/** Presses «حفظ وطباعة» and returns the download of the PDF that follows the save. */
export async function saveAndPrint(page: Page): Promise<Download> {
    await retryDownloadsOn429(page, PDF_PATH);

    // Each step is awaited on its own, so a failure names the step (the PDF request or the file).
    const pdfResponse = page.waitForResponse((r) =>
        PDF_PATH.test(new URL(r.url()).pathname),
    );
    const downloaded = page.waitForEvent('download');

    await page.getByRole('button', { name: 'حفظ وطباعة' }).click();

    expect((await pdfResponse).status(), 'PDF request').toBe(200);

    return downloaded;
}

/** «رجوع» of the letter's page: the way back to where the letter was asked for. */
export async function goBackFromLetter(page: Page): Promise<void> {
    await page.getByRole('link', { name: 'رجوع', exact: true }).click();
}
