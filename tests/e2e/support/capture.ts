import type { Page, TestInfo } from '@playwright/test';

/** Kept in the output folder, which the E2E workflow uploads so the look can be reviewed. */
export async function capture(
    page: Page,
    testInfo: TestInfo,
    name: string,
    fullPage = false,
) {
    const path = testInfo.outputPath(`${name}.png`);

    await page.screenshot({ path, fullPage, animations: 'disabled' });
    await testInfo.attach(name, { path, contentType: 'image/png' });
}
