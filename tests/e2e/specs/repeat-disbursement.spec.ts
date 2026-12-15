import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';

const data = seed();

test.describe('repeat a disbursement (manager)', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: stateFile('manager') });

    test('disburses a new study from the dialog with another amount', async ({
        page,
    }) => {
        await page.goto(`/case-studies/${data.case_studies.repeat.id}`);
        await page.getByRole('button', { name: 'صرف جديد' }).click();

        const dialog = page.getByRole('dialog', {
            name: 'صرف جديد لنفس الشخص',
        });

        await expect(dialog).toBeVisible();
        await expect(
            dialog.getByRole('link', { name: 'تعديل البيانات أولاً' }),
        ).toBeVisible();
        await dialog.locator('#disburse-amount').fill('75');
        await dialog.getByRole('button', { name: 'تأكيد الصرف' }).click();

        await expect(
            page.getByText('تم صرف دراسة جديدة برقم الصادر').first(),
        ).toBeVisible();
        await expect(page).not.toHaveURL(
            new RegExp(`/case-studies/${data.case_studies.repeat.id}$`),
        );
        await expect(page.getByText('تم الصرف').first()).toBeVisible();
    });

    test('an incomplete study opens the filled form instead of the dialog', async ({
        page,
    }) => {
        await page.goto(`/case-studies/${data.case_studies.repeat_form.id}`);
        await page.getByRole('link', { name: 'صرف جديد' }).click();

        await expect(page).toHaveURL(
            new RegExp(
                `/case-studies/create\\?from=${data.case_studies.repeat_form.id}$`,
            ),
        );
        await expect(
            page.getByText('البيانات معبّأة من الدراسة'),
        ).toBeVisible();
    });

    test('the person page offers it on a disbursed study and opens the dialog', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`/persons/${data.persons.repeat.id}?tab=cases`);
        await page.getByRole('link', { name: 'صرف جديد' }).first().click();

        await expect(
            page.getByRole('dialog', { name: 'صرف جديد لنفس الشخص' }),
        ).toBeVisible();
    });
});

test.describe('repeat a disbursement (studies viewer without create or approve)', () => {
    test.use({ storageState: stateFile('studies') });

    test('sees the study but has no button, and the server refuses the post', async ({
        page,
    }) => {
        const id = data.case_studies.repeat.id;
        const response = await page.goto(`/case-studies/${id}`);

        expect(response?.status()).toBe(200);
        await expect(
            page.getByText(String(data.case_studies.repeat.number)).first(),
        ).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'صرف جديد' }),
        ).toHaveCount(0);
        await expect(
            page.getByRole('link', { name: 'صرف جديد' }),
        ).toHaveCount(0);

        const refused = await page.request.post(`/case-studies/${id}/repeat`, {
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    (await page.context().cookies()).find(
                        (cookie) => cookie.name === 'XSRF-TOKEN',
                    )?.value ?? '',
                ),
            },
            data: {
                amount: '10',
                currency: 'ILS',
                budget_fund_id: null,
                seen_disbursements: 1,
            },
        });

        expect(refused.status()).toBe(403);
    });
});

test.describe('repeat a disbursement (viewer without create)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('has no button on the person page', async ({ page }) => {
        await page.goto(`/persons/${data.persons.repeat.id}?tab=cases`);

        await expect(
            page.getByRole('link', { name: 'صرف جديد' }),
        ).toHaveCount(0);
    });
});
