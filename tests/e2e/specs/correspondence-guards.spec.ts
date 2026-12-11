import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();

/**
 * The seeded recipient is set (other specs print letters), so the "not set yet" state is shown by flipping the page's
 * own prop in the document the server sent. The server's refusal itself is covered by the Pest feature tests.
 */
async function pretendRecipientUnset(page: Page, urlGlob: string) {
    await page.route(urlGlob, async (route) => {
        const response = await route.fetch();
        const body = (await response.text()).replace(
            /(&quot;|")recipient_set\1:true/g,
            '$1recipient_set$1:false',
        );

        await route.fulfill({
            response,
            body,
            headers: {
                ...response.headers(),
                'content-length': String(Buffer.byteLength(body)),
            },
        });
    });
}

test.describe('correspondence guards (researcher)', () => {
    test.use({ storageState: stateFile('researcher') });

    test('the study page disables the button with a hint while the recipient is not set', async ({
        page,
    }) => {
        await pretendRecipientUnset(
            page,
            `**/case-studies/${data.case_studies.corr_one.id}`,
        );
        await page.goto(`/case-studies/${data.case_studies.corr_one.id}`);

        await expect(
            page.getByRole('button', { name: 'إرسال مراسلة', exact: true }),
        ).toBeDisabled();
        await expect(
            page.getByText('لا يمكن إرسال مراسلة قبل تحديد المرسل إليه'),
        ).toBeVisible();
    });

    test('the group button stays disabled below two studies and opens at two', async ({
        page,
    }) => {
        await page.goto('/correspondences/create');
        await page.getByRole('combobox', { name: 'المحافظة' }).click();
        await page.getByRole('option', { name: data.governorates.a }).click();
        await page.waitForURL(/governorate_id=\d+/);
        await page.getByRole('combobox', { name: 'العملة' }).click();
        await page.getByRole('option', { name: 'دولار' }).click();
        await expect(
            page.getByText(data.persons.corr_two.name).first(),
        ).toBeVisible();

        const create = page.getByRole('button', { name: /^إنشاء المراسلة/ });

        await page
            .getByLabel(/^تحديد \d/)
            .first()
            .check();
        await expect(create).toBeDisabled();
        await expect(page.locator('[data-slot="group-min-hint"]')).toBeVisible();

        await page.getByLabel('تحديد كل دراسات الصفحة').first().check();
        await expect(create).toBeEnabled();
    });
});

test.describe('letter settings notice (system manager)', () => {
    test.use({ storageState: stateFile('manager') });

    test('marks the recipient as not set yet when it still holds the default', async ({
        page,
    }) => {
        await pretendRecipientUnset(page, '**/admin/letter-settings');
        await page.goto('/admin/letter-settings');
        await page.getByRole('tab', { name: 'المراسلة' }).click();

        await expect(page.getByText('المرسل إليه غير محدد بعد')).toBeVisible();
    });
});
