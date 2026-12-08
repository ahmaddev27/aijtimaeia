import type { Page } from '@playwright/test';

/**
 * Picks an option of an open Radix select with the keyboard. A pointer click can fail with "outside of the viewport"
 * when the popup opens near the edge of a long form, while focus plus Enter does not depend on its position.
 */
export async function pickOption(page: Page, name: string) {
    const option = page.getByRole('option', { name, exact: true }).first();

    await option.waitFor();
    await option.focus();
    await page.keyboard.press('Enter');
}
