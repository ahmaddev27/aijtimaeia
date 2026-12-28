import type { Page } from '@playwright/test';
import { expect } from '@playwright/test';

/**
 * On a phone the buttons of a page rest on the tab bar, wherever the page is scrolled to, and at
 * its end they do not lie over the last thing above them.
 */
export async function expectActionBarOnTabBar(page: Page) {
    const bar = page.locator('[data-sticky-actions]');
    const tabs = page.getByRole('navigation', { name: 'التنقل الرئيسي' });
    const gap = async () => {
        const [actions, navigation] = [
            await bar.boundingBox(),
            await tabs.boundingBox(),
        ];

        return Math.abs(navigation!.y - (actions!.y + actions!.height));
    };

    await page.evaluate(() => window.scrollTo(0, 0));
    await expect.poll(gap).toBeLessThanOrEqual(1);

    await page.evaluate(() =>
        window.scrollTo(0, document.documentElement.scrollHeight),
    );
    await expect.poll(gap).toBeLessThanOrEqual(1);

    const above = await bar.evaluate(
        (element) =>
            element.previousElementSibling!.getBoundingClientRect().bottom -
            element.getBoundingClientRect().top,
    );
    expect(above).toBeLessThanOrEqual(1);
}
