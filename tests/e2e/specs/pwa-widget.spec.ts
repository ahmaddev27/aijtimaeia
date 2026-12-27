import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { capture } from '../support/capture';

// The install / update widget (#424). The browser's install event and a newer build are both simulated: the first
// with a synthetic event, the second with a routed Vite manifest. Workers are blocked so the route sees every request.
const SETTINGS = '/settings/appearance';
const MANIFEST = '**/build/manifest.json';
const PUBLIC = process.env.INTAKE_URL ?? 'http://localhost:8000';
const DESKTOP = { width: 1280, height: 800 };
const PHONE = { width: 360, height: 740 };
const IPHONE_AGENT =
    'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

type Probe = Window & {
    installPrompted?: boolean;
    stayed?: boolean;
    workerCalls?: number;
};

const trigger = (page: Page) => page.locator('[data-test="pwa-trigger"]');
const section = (page: Page) =>
    page.getByRole('region', { name: 'التطبيق', exact: true });

async function openSettings(page: Page) {
    await page.goto(SETTINGS);
    await expect(section(page)).toBeVisible();
}

/** Answers false when the app took the event over. */
async function offerInstall(page: Page) {
    return page.evaluate(() => {
        const event = Object.assign(
            new Event('beforeinstallprompt', { cancelable: true }),
            {
                prompt: () => {
                    (window as Probe).installPrompted = true;

                    return Promise.resolve();
                },
                userChoice: Promise.resolve({ outcome: 'accepted' }),
            },
        );

        return window.dispatchEvent(event);
    });
}

const becomeVisible = (page: Page) =>
    page.evaluate(() => {
        document.dispatchEvent(new Event('visibilitychange'));
    });

async function deployNewBuild(page: Page) {
    await page.route(MANIFEST, (route) =>
        route.fulfill({
            json: {
                'resources/js/app.tsx': { file: 'assets/app-next-build.js' },
            },
        }),
    );
    await becomeVisible(page);
}

/** Looks for a new build and waits until the page had time to apply the answer. */
async function checkForBuild(page: Page) {
    const answered = page.waitForResponse(MANIFEST);

    await becomeVisible(page);
    await (await answered).finished();
    // A second read of the same file settles after the page's own, then two frames let it render.
    await page.evaluate(async () => {
        await (
            await fetch('/build/manifest.json', { cache: 'no-store' })
        ).json();
        await new Promise((done) =>
            requestAnimationFrame(() => requestAnimationFrame(done)),
        );
    });
}

const closeNotice = (page: Page) =>
    page.getByRole('button', { name: 'إغلاق الإشعار' }).click();

async function openAccountMenu(page: Page, phone: boolean) {
    await (
        phone
            ? page.getByRole('button', { name: 'قائمة الحساب' })
            : page.locator('[data-test="sidebar-menu-button"]')
    ).click();
}

async function settled(dialog: Locator) {
    await expect(dialog).toBeVisible();
    await dialog.evaluate((element) =>
        Promise.all(element.getAnimations().map((motion) => motion.finished)),
    );
}

async function expectNoSidewaysScroll(page: Page) {
    const overflow = await page.evaluate(
        () =>
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
    );

    expect(overflow).toBeLessThanOrEqual(0);
}

async function expectTouchTargets(targets: Locator) {
    for (const target of await targets.all()) {
        const box = await target.boundingBox();

        expect(box?.width).toBeGreaterThanOrEqual(43.5);
        expect(box?.height).toBeGreaterThanOrEqual(43.5);
    }
}

for (const phone of [false, true]) {
    for (const theme of ['light', 'dark']) {
        const size = phone ? 'phone' : 'desktop';

        test.describe(`pwa widget on a ${size}, ${theme}`, () => {
            test.use({
                storageState: stateFile('manager'),
                viewport: phone ? PHONE : DESKTOP,
                hasTouch: phone,
                isMobile: phone,
                serviceWorkers: 'block',
            });

            test.beforeEach(async ({ page }) => {
                await page.addInitScript((value) => {
                    window.localStorage.setItem('appearance', value);
                }, theme);
                await openSettings(page);
                await expect(trigger(page)).toHaveCount(0);
            });

            test('offers install, and «لاحقاً» survives a reload', async ({
                page,
            }, testInfo) => {
                await offerInstall(page);
                await closeNotice(page);
                await expectNoSidewaysScroll(page);
                await trigger(page).click();

                const dialog = page.getByRole('dialog', {
                    name: 'تثبيت التطبيق',
                });
                await settled(dialog);
                const box = await dialog.boundingBox();
                const bottom = (box?.y ?? 0) + (box?.height ?? 0);

                if (phone) {
                    // A bottom sheet, with every button large enough for a finger.
                    expect(bottom).toBeGreaterThanOrEqual(PHONE.height - 1);
                    await expectTouchTargets(dialog.getByRole('button'));
                    await expectTouchTargets(trigger(page));
                } else {
                    expect(bottom).toBeLessThan(DESKTOP.height);
                }

                if (theme === 'light') {
                    await capture(page, testInfo, `pwa-install-${size}`);
                }

                await dialog.getByRole('button', { name: 'لاحقاً' }).click();
                await expect(trigger(page)).toHaveCount(0);

                await page.reload();
                await expect(section(page)).toBeVisible();
                await offerInstall(page);

                // The menu item proves the event was captured before the menu was opened.
                await openAccountMenu(page, phone);
                await expect(trigger(page)).toHaveCount(0);
                await page
                    .getByRole('menuitem', { name: 'تثبيت التطبيق' })
                    .click();
                await dialog.getByRole('button', { name: 'تثبيت' }).click();

                await expect(dialog).toBeHidden();
                expect(
                    await page.evaluate(
                        () => (window as Probe).installPrompted,
                    ),
                ).toBe(true);
            });

            test('offers an update and reloads only from the button', async ({
                page,
            }, testInfo) => {
                // The deployed build is the running one: no offer.
                await checkForBuild(page);
                await expect(trigger(page)).toHaveCount(0);

                await page.reload();
                await expect(section(page)).toBeVisible();
                await page.evaluate(() => {
                    (window as Probe).stayed = true;
                });
                await deployNewBuild(page);

                await expect(trigger(page)).toHaveAccessibleName(
                    'تحديث متوفر',
                );
                await expectNoSidewaysScroll(page);
                await page
                    .getByRole('button', { name: 'تحديث', exact: true })
                    .click();

                const dialog = page.getByRole('dialog', {
                    name: 'تحديث جديد متوفر',
                });
                await settled(dialog);

                if (phone) {
                    await expectTouchTargets(dialog.getByRole('button'));
                    await expectTouchTargets(trigger(page));
                }

                if (theme === 'light') {
                    await capture(page, testInfo, `pwa-update-${size}`);
                }

                expect(
                    await page.evaluate(() => (window as Probe).stayed),
                ).toBe(true);

                await page.unroute(MANIFEST);
                const reloaded = page.waitForEvent('load');
                await dialog
                    .getByRole('button', { name: 'تحديث الآن' })
                    .click();
                await reloaded;

                await expect(section(page)).toBeVisible();
                expect(
                    await page.evaluate(() => (window as Probe).stayed),
                ).toBeUndefined();
                await checkForBuild(page);
                await expect(trigger(page)).toHaveCount(0);
            });
        });
    }
}

test.describe('pwa widget guards', () => {
    test.use({
        storageState: stateFile('manager'),
        serviceWorkers: 'block',
    });

    test('an update never drops unsaved input without a question', async ({
        page,
    }) => {
        await page.goto('/persons/create');
        const name = page.locator('#full_name');
        await name.fill('اسم تجريبي لم يُحفظ');
        await deployNewBuild(page);
        await closeNotice(page);
        await trigger(page).click();

        const dialog = page.getByRole('dialog', { name: 'تحديث جديد متوفر' });
        await expect(
            dialog.getByText('في هذه الصفحة تعديلات لم تُحفظ بعد.'),
        ).toBeVisible();

        let asked = '';
        page.once('dialog', (native) => {
            asked = native.type();
            void native.dismiss();
        });
        await dialog.getByRole('button', { name: 'تحديث الآن' }).click();

        await expect.poll(() => asked).toBe('beforeunload');
        await expect(name).toHaveValue('اسم تجريبي لم يُحفظ');
    });

    test('an installed app is offered no install', async ({ page }) => {
        await page.addInitScript(() => {
            const original = window.matchMedia.bind(window);

            window.matchMedia = (query) =>
                original(
                    query === '(display-mode: standalone)' ? 'all' : query,
                );
        });
        await openSettings(page);
        await offerInstall(page);

        await expect(
            section(page).getByText('التطبيق مثبّت على هذا الجهاز.'),
        ).toBeVisible();
        await expect(trigger(page)).toHaveCount(0);
    });
});

test.describe('pwa widget on an iPhone', () => {
    test.use({
        storageState: stateFile('manager'),
        viewport: PHONE,
        hasTouch: true,
        isMobile: true,
        userAgent: IPHONE_AGENT,
        serviceWorkers: 'block',
    });

    test('shows the two steps once, with no install button', async ({
        page,
    }) => {
        await openSettings(page);
        await closeNotice(page);
        await trigger(page).click();

        const dialog = page.getByRole('dialog', {
            name: 'إضافة إلى الشاشة الرئيسية',
        });
        await expect(
            dialog.getByRole('listitem').first(),
        ).toHaveText('اضغط زر المشاركة في المتصفح.');
        await expect(
            dialog.getByRole('button', { name: 'تثبيت' }),
        ).toHaveCount(0);
        await dialog.getByRole('button', { name: 'فهمت' }).click();
        await expect(trigger(page)).toHaveCount(0);

        await page.reload();
        await expect(section(page)).toBeVisible();
        await expect(trigger(page)).toHaveCount(0);
    });
});

test.describe('public request link', () => {
    test('has no widget, manifest or service worker', async ({ page }) => {
        await page.addInitScript(() => {
            const probe = window as Probe;
            probe.workerCalls = 0;
            navigator.serviceWorker.register = () => {
                probe.workerCalls = (probe.workerCalls ?? 0) + 1;

                return Promise.reject(new Error('not on the public link'));
            };
        });
        const response = await page.goto(`${PUBLIC}/`);
        await page.waitForLoadState('load');

        // The real form is on screen, so the absences below are not those of an error page.
        expect(response?.status()).toBe(200);
        await expect(page.locator('#national-id')).toBeVisible();
        expect(await offerInstall(page)).toBe(true);

        await expect(trigger(page)).toHaveCount(0);
        await expect(page.locator('link[rel="manifest"]')).toHaveCount(0);
        expect(await page.evaluate(() => (window as Probe).workerCalls)).toBe(
            0,
        );
    });
});

test.describe('install from the login page', () => {
    test.use({
        storageState: { cookies: [], origins: [] },
        serviceWorkers: 'block',
    });

    test('offers install before anybody signs in', async ({
        page,
    }, testInfo) => {
        await page.goto('/login');
        await expect(page.getByLabel('اسم المستخدم')).toBeVisible();

        const install = page.locator('[data-test="login-install"]');
        await expect(install).toHaveCount(0);
        await offerInstall(page);
        await expect(install).toBeVisible();
        await capture(page, testInfo, 'pwa-install-login');
        await install.click();

        await expect(install).toHaveCount(0);
        expect(
            await page.evaluate(() => (window as Probe).installPrompted),
        ).toBe(true);
    });
});
