import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';

/** Finds a study on the approval screen by its outgoing number (the current year is implied). */
export async function findByNumber(page: Page, number: number) {
    await page.goto('/disbursements');
    await page
        .getByPlaceholder('رقم الصادر أو الهوية أو الاسم')
        .fill(String(number));
    await page.getByRole('button', { name: 'بحث', exact: true }).click();

    const card = page.getByLabel(new RegExp(`^دراسة ${number}`));

    await expect(card).toBeVisible();

    return card;
}

/** Finds a humanitarian case on the approval screen: choose the section first, then search its outgoing number. */
export async function findExternalByNumber(page: Page, number: number) {
    await page.goto('/disbursements');
    await page.getByRole('button', { name: 'حالات إنسانية' }).click();
    await page.getByPlaceholder('رقم صادر الحالة الإنسانية').fill(String(number));
    await page.getByRole('button', { name: 'بحث', exact: true }).click();

    const card = page.getByLabel(new RegExp(`^حالة ${number}`));

    await expect(card).toBeVisible();

    return card;
}
