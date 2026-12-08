import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';

/** Types into the persons search box. It only fills; the debounced results are awaited by the caller via expectFound. */
export async function searchPersons(page: Page, text: string) {
    await page.goto('/persons');
    await page.locator('#person-search').fill(text);
}

export function personLink(page: Page, name: string) {
    return page.getByRole('link', { name, exact: true }).first();
}

export async function expectFound(page: Page, name: string) {
    await expect(personLink(page, name)).toBeVisible();
}
