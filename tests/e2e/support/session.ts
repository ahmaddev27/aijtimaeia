import type { Page } from '@playwright/test';
import { password } from './accounts';

export const EMPTY_SESSION = { cookies: [], origins: [] };

/** Signs in through the real login form (for the specs that need their own, throw-away session). */
export async function signIn(
    page: Page,
    username: string,
    secret = password(),
) {
    await page.goto('/login');
    await page.locator('#username').fill(username);
    await page.locator('#password').fill(secret);
    await page.locator('[data-test="login-button"]').click();
}
