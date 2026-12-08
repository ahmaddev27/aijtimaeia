import fs from 'node:fs';
import { chromium } from '@playwright/test';
import type { FullConfig } from '@playwright/test';
import { password, ROLES, STATE_DIR, stateFile } from './accounts';
import type { Role } from './accounts';

async function login(
    baseURL: string,
    role: Role,
    browser: Awaited<ReturnType<typeof chromium.launch>>,
) {
    const context = await browser.newContext({ baseURL, locale: 'ar' });
    const page = await context.newPage();

    await page.goto('/login');
    await page.locator('#username').fill(ROLES[role]);
    await page.locator('#password').fill(password());
    await page.locator('[data-test="login-button"]').click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
    await context.storageState({ path: stateFile(role) });
    await context.close();
}

/** Logs every role in once through the real login form and keeps its session for the specs. */
export default async function globalSetup(config: FullConfig) {
    const baseURL = config.projects[0].use.baseURL ?? 'http://127.0.0.1:8000';
    const browser = await chromium.launch();

    fs.mkdirSync(STATE_DIR, { recursive: true });

    for (const role of Object.keys(ROLES) as Role[]) {
        await login(baseURL, role, browser);
    }

    await browser.close();
}
