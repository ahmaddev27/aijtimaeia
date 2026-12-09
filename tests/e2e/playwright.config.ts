import { defineConfig, devices } from '@playwright/test';

/**
 * Browser end-to-end suite (.github/workflows/e2e.yml). It runs against a served app whose database was seeded by
 * E2eSeeder, which holds fake data only. The npm package and the CI image must stay on the same version as
 * PLAYWRIGHT_VERSION in .github/workflows/mobile.yml: change all three together.
 */
export default defineConfig({
    testDir: './specs',
    globalSetup: './support/global-setup.ts',
    outputDir: './.out',
    timeout: 45_000,
    globalTimeout: 15 * 60_000,
    expect: { timeout: 10_000 },
    workers: 2,
    fullyParallel: false,
    // No retries: the mutating specs change seeded rows that are never reset, so a retry would fail misleadingly.
    retries: 0,
    forbidOnly: Boolean(process.env.CI),
    reporter: [
        ['list'],
        ['html', { outputFolder: './.report', open: 'never' }],
    ],
    use: {
        baseURL: process.env.BASE_URL ?? 'http://127.0.0.1:8000',
        locale: 'ar',
        timezoneId: 'Europe/Bucharest',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
        acceptDownloads: true,
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
